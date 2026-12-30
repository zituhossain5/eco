<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\DigitalDownload;
use App\Models\Customer;
use App\Services\FacebookCapiService;
use App\Services\GatewayPayment;
use App\Support\OrderLink;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Session;
use Toastr;
use Illuminate\Support\Str;

class BkashController extends Controller
{
    private $base_url;
    private $app_key;
    private $app_secret;
    private $username;
    private $password;
    protected $facebookCapiService;

    public function __construct(FacebookCapiService $facebookCapiService)
    {
        $this->facebookCapiService = $facebookCapiService;
        // 👇 সমস্যা ১: আপনার PaymentGateway টেবিলে যদি 'status' কলাম না থাকে, তাহলে এটি 'active' বা 'is_active' হতে পারে। 
        // তবে সাধারণত এটি 'status' থাকে। যদি এখানে এরর দেয়, তবে কলাম নাম চেক করুন।
        $bkash_gateway = PaymentGateway::where(['status'=> 1, 'type'=>'bkash'])->first();
        
        if($bkash_gateway) {
            $this->base_url  = $bkash_gateway->base_url;
            $this->app_key   = $bkash_gateway->app_key;
            $this->app_secret= $bkash_gateway->app_secret;
            $this->username  = $bkash_gateway->username;
            $this->password  = $bkash_gateway->password;
        } else {
            // স্যান্ডবক্স ক্রেডেনশিয়াল (ডেভেলপমেন্টের জন্য)
            $this->base_url  = 'https://tokenized.pay.bka.sh/v1.2.0-beta';
            $this->app_key   = ''; 
            $this->app_secret= '';
            $this->username  = '';
            $this->password  = '';
        }
    }

    public function authHeaders(){
        return [
            'Content-Type:application/json',
            'Authorization:' . $this->grant(),
            'X-APP-Key:'.$this->app_key
        ];
    }
          
    public function curlWithBody($url,$header,$method,$body_data_json){
        // Header lines ("Name:value") as an array of name => value
        $headers = [];
        foreach ($header as $line) {
            [$name, $value] = explode(':', $line, 2);
            $headers[$name] = $value;
        }

        return Http::withHeaders($headers)
            ->withOptions(['force_ip_resolve' => 'v4'])
            ->connectTimeout(10)->timeout(30)
            ->withBody($body_data_json, 'application/json')
            ->send($method, $this->base_url.$url)
            ->body();
    }

    public function grant()
    {
        if (blank($this->app_key) || blank($this->app_secret)) {
            return null;
        }

        $header = [
            'Content-Type:application/json',
            'username:'.$this->username,
            'password:'.$this->password
        ];

        $body_data = ['app_key'=> $this->app_key, 'app_secret'=>$this->app_secret];
        $body_data_json = json_encode($body_data);

        $response = $this->curlWithBody('/tokenized/checkout/token/grant',$header,'POST',$body_data_json);
        
        // টোকেন এরর হ্যান্ডলিং
        $decoded_response = json_decode($response);
        if(isset($decoded_response->id_token)) {
            return $decoded_response->id_token;
        } else {
            return null; 
        }
    }

    public function create(Request $request)
    {      
        $order = Order::where('id',$request->order_id)->firstOrFail();

        if (GatewayPayment::isPaid($order)) {
            return redirect(OrderLink::url($order));
        }
        $amount = GatewayPayment::amountToPay($order);

        $orderId = $order->id;
        $token = $this->grant();
        
        if(!$token){
             Toastr::error('Invalid API Credentials', 'Error!');
             return redirect()->back();
        }

        $header = [
            'Content-Type:application/json',
            'Authorization:' . $token,
            'X-APP-Key:'.$this->app_key
        ];

        // The current store's own address (env() is empty once config is cached, and names one store).
        $baseUrl = rtrim(url('/'), '/');
        $callbackURL = $baseUrl . '/bkash/checkout-url/callback?orderId=' . $orderId . '&key=' . OrderLink::key($orderId);

        $body_data = [
            'mode'              => '0011',
            'payerReference'    => ' ',
            'callbackURL'       => $callbackURL,
            'amount'            => $amount,
            'currency'          => 'BDT',
            'intent'            => 'sale',
            // bKash gives this number back with the payment: it says which order the money is for.
            'merchantInvoiceNumber' => "Inv" . $orderId . 'x' . Str::random(10),
        ];

        $body_data_json = json_encode($body_data);

        $response = $this->curlWithBody('/tokenized/checkout/create',$header,'POST',$body_data_json);
        $res = json_decode($response);

        if (isset($res->paymentID) && isset($res->bkashURL)) {
            Session::put('bkash_payments', array_slice((array) Session::get('bkash_payments', []) + [$res->paymentID => $orderId], -5, null, true));
            return redirect($res->bkashURL);
        } else {
            Toastr::error('bKash payment create failed', 'Error!');
            return redirect()->back();
        }
    }

    public function execute($paymentID)
    {
        $header =$this->authHeaders();
        $body_data = [
            'paymentID' => $paymentID
        ];
        $body_data_json=json_encode($body_data);
        $response = $this->curlWithBody('/tokenized/checkout/execute',$header,'POST',$body_data_json);
        return $response;
    }

    public function query($paymentID)
    {
        $header =$this->authHeaders();
        $body_data = [
            'paymentID' => $paymentID,
        ];
        $body_data_json=json_encode($body_data);
        $response = $this->curlWithBody('/tokenized/checkout/payment/status',$header,'POST',$body_data_json);
        return $response;
    }

    /**
     * The payment as bKash's own server reports it, or null when it is not completed.
     *
     * @return array{amount: float, trx_id: ?string, invoice: string}|null
     */
    private function completedPayment(string $paymentID): ?array
    {
        if ($paymentID === '' || blank($this->app_key)) {
            return null;
        }

        // execute() takes the money. No clear answer, or a page opened twice: ask for the status.
        foreach (['execute', 'query'] as $question) {
            $answer = json_decode((string) rescue(fn () => $this->{$question}($paymentID), '', true), true);
            if (is_array($answer) && ($answer['statusCode'] ?? null) === '0000' && ($answer['transactionStatus'] ?? null) === 'Completed') {
                return [
                    'amount' => (float) ($answer['amount'] ?? 0),
                    'trx_id' => $answer['trxID'] ?? null,
                    'invoice' => (string) ($answer['merchantInvoiceNumber'] ?? $answer['merchantInvoice'] ?? ''),
                ];
            }
        }

        return null;
    }

    /** The order this payment was made for: never the number in the address, which anybody can change. */
    private function orderOf(string $paymentID, string $invoice): ?Order
    {
        $orderId = preg_match('/^Inv([0-9]+)x/', $invoice, $parts)
            ? (int) $parts[1]
            : (((array) Session::get('bkash_payments', []))[$paymentID] ?? null);

        return $orderId ? Order::find($orderId) : null;
    }

    public function callback(Request $request)
    {
        $paymentID = is_string($request->paymentID) ? $request->paymentID : '';
        $back = redirect()->route('customer.order_success', ['id' => (int) $request->orderId, 'key' => $request->query('key')]);

        if ($request->status == 'failure') {
            Toastr::error('Opps, Your bkash payment failed', 'Failed!');

            return $back;
        }
        if ($request->status == 'cancel') {
            Toastr::error('Opps, Your bkash payment cancelled', 'Cancelled!');

            return $back;
        }

        $paid = $this->completedPayment($paymentID);
        if (! $paid) {
            Toastr::error('Opps, Your bkash payment failed', 'Failed!');

            return $back;
        }

        $order = $this->orderOf($paymentID, $paid['invoice']);
        if (! $order) {
            Log::error('bKash payment received, but its order is not known', ['payment_id' => $paymentID, 'trx_id' => $paid['trx_id'], 'amount' => $paid['amount'], 'invoice' => $paid['invoice'], 'order_in_address' => $request->orderId]);
            Toastr::error('We received a bKash payment but could not find its order. Please contact us with your bKash TrxID '.$paid['trx_id'].'.', 'Error!');

            return $back;
        }

        if (GatewayPayment::received($order, 'bkash', $paid['amount'], $paid['trx_id'] ?: $paymentID)) {
            $payment = Payment::where('order_id', $order->id)->first();

            // Digital Download Create
            $this->createDigitalDownloads($order);
            
            // Send Facebook Purchase event
            try {
                $customer = Customer::find($order->customer_id);
                $userData = [];
                
                // Get customer email or phone
                if ($customer && $customer->email) {
                    $userData['email'] = $customer->email;
                } elseif ($customer && $customer->phone) {
                    $userData['phone'] = $customer->phone;
                }
                
                // Get shipping phone if available
                $shipping = \App\Models\Shipping::where('order_id', $order->id)->first();
                if (empty($userData['phone']) && $shipping && $shipping->phone) {
                    $userData['phone'] = $shipping->phone;
                }
                
                // Get Facebook Pixel cookies if available
                if (isset($_COOKIE['_fbp'])) {
                    $userData['fbp'] = $_COOKIE['_fbp'];
                }
                if (isset($_COOKIE['_fbc'])) {
                    $userData['fbc'] = $_COOKIE['_fbc'];
                }
                
                // Send Purchase event after response is sent (non-blocking)
                register_shutdown_function(function () use ($order, $payment, $userData) {
                    try {
                        $orderDetails = $order->orderdetails ?? \App\Models\Order::with('orderdetails')->find($order->id)?->orderdetails ?? collect();
                        $contentIds  = $orderDetails->pluck('product_id')->map(fn($id) => (string)$id)->values()->toArray();
                        $contents    = $orderDetails->map(fn($i) => ['id' => (string)$i->product_id, 'quantity' => (int)$i->qty, 'item_price' => (float)$i->sale_price])->values()->toArray();
                        app(\App\Services\FacebookCapiService::class)->sendEvent('Purchase', [
                            'currency'     => 'BDT',
                            'value'        => $payment->amount ?? $order->amount,
                            'order_id'     => $order->invoice_id ?? $order->id,
                            'content_ids'  => $contentIds,
                            'contents'     => $contents,
                            'num_items'    => count($contents),
                            'content_type' => 'product',
                        ], $userData, [
                            'event_id'         => 'purchase_' . ($order->invoice_id ?? $order->id),
                            'event_source_url' => request()->fullUrl(),
                        ]);
                    } catch (\Exception $e) {
                        \Log::error('Facebook CAPI Purchase event failed for order ' . $order->id . ': ' . $e->getMessage());
                    }
                });
            } catch (\Exception $e) {
                \Log::error('Facebook CAPI setup failed for order ' . $order->id . ': ' . $e->getMessage());
            }
            
        }

        if (GatewayPayment::isPaid($order)) {
            Toastr::success('Thanks, Your bkash payment successfully done', 'Success!');
        } else {
            Toastr::error('Your bKash payment is less than the order total. Please contact us.', 'Error!');
        }

        return redirect(OrderLink::url($order));
    }
 
    // Refund methods remain same...
    public function getRefund(Request $request)
    {
        return view('CheckoutURL.refund');
    }

    public function refund(Request $request)
    {
        $header =$this->authHeaders();
        $body_data = [
            'paymentID' => $request->paymentID,
            'amount' =>  $request->amount,
            'trxID' => $request->trxID,
            'sku' => 'sku',
            'reason' => 'Quality issue'
        ];
       
        $body_data_json=json_encode($body_data);
        $response = $this->curlWithBody('/tokenized/checkout/payment/refund',$header,'POST',$body_data_json);

        return view('CheckoutURL.refund')->with([
            'response' => $response,
        ]);
    }
    
    public function getRefundStatus(Request $request)
    {
        return view('CheckoutURL.refund-status');
    }

    public function refundStatus(Request $request)
    {       
        Session::forget('bkash_token');  
        $token = $this->grant();
        Session::put('bkash_token', $token);

        $header =$this->authHeaders();

        $body_data = [
            'paymentID' => $request->paymentID,
            'trxID' => $request->trxID,
        ];
        $body_data_json = json_encode($body_data);

        $response = $this->curlWithBody('/tokenized/checkout/payment/refund',$header,'POST',$body_data_json);
                
        return view('CheckoutURL.refund-status')->with([
            'response' => $response,
        ]);
    }

    private function createDigitalDownloads(Order $order)
    {
        $order->loadMissing('orderdetails.product');

        foreach ($order->orderdetails as $item) {
            $product = $item->product;

            if ($product && $product->is_digital == 1 && $product->digital_file) {
                DigitalDownload::firstOrCreate(
                    [
                        'order_id'    => $order->id,
                        'product_id'  => $product->id,
                        'customer_id' => $order->customer_id,
                    ],
                    [
                        'token'               => Str::uuid(),
                        'file_path'           => $product->digital_file,
                        'remaining_downloads' => $product->download_limit ?? 5,
                        'expires_at'          => $product->download_expire_days
                                                    ? now()->addDays($product->download_expire_days)
                                                    : null,
                    ]
                );
            }
        }
    }
}
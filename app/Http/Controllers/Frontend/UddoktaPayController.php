<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\Shipping;
use App\Models\Payment;
use App\Models\Customer;
use App\Models\DigitalDownload; 
use App\Services\FacebookCapiService;
use App\Services\GatewayPayment;
use App\Support\OrderLink;
use UddoktaPay\LaravelSDK\UddoktaPay;
use UddoktaPay\LaravelSDK\Requests\CheckoutRequest;
use UddoktaPay\LaravelSDK\Responses\VerifyResponse;
use UddoktaPay\LaravelSDK\Exceptions\UddoktaPayException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class UddoktaPayController extends Controller
{
    protected $facebookCapiService;

    public function __construct(FacebookCapiService $facebookCapiService)
    {
        $this->facebookCapiService = $facebookCapiService;
    }

    /** Null when no UddoktaPay key is set. */
    private function gateway(): ?UddoktaPay
    {
        [$key, $url] = [env('UDDOKTAPAY_API_KEY'), env('UDDOKTAPAY_API_URL')];

        return filled($key) && filled($url) ? UddoktaPay::make($key, $url) : null;
    }

    /** Counts a payment that UddoktaPay's own server confirmed. True when it made the order paid. */
    private function count(Order $order, VerifyResponse $response): bool
    {
        $answer = $response->toArray();
        // An answer without an amount: the amount was set by us at checkout.
        $amount = is_numeric($answer['amount'] ?? null) ? (float) $answer['amount'] : GatewayPayment::amountToPay($order);
        if (! GatewayPayment::received($order, 'uddoktapay', $amount, $response->transactionId(), $response->senderNumber())) {
            return false;
        }
        $this->createDigitalDownloads($order);

        return true;
    }

    /**
     * Reseller wallet deposit checkout - redirect to UddoktaPay
     */
    public function depositCheckout($deposit_id)
    {
        $deposit = \App\Models\ResellerDeposit::where('id', $deposit_id)->where('status', 'pending')->firstOrFail();
        $user = $deposit->user;
        $authUser = \Illuminate\Support\Facades\Auth::guard('admin')->user();
        if (!$authUser || $authUser->id != $user->id) {
            return redirect()->route('reseller.dashboard')->with('error', 'Unauthorized.');
        }

        $uddoktapay = UddoktaPay::make(env('UDDOKTAPAY_API_KEY'), env('UDDOKTAPAY_API_URL'));
        try {
            $checkoutRequest = CheckoutRequest::make()
                ->setFullName($user->name ?? 'Reseller')
                ->setEmail($user->email ?? 'reseller@example.com')
                ->setAmount((float) $deposit->amount)
                ->addMetadata('payment_type', 'deposit')
                ->addMetadata('deposit_id', $deposit->id)
                ->addMetadata('user_id', $user->id)
                ->setRedirectUrl(route('uddoktapay.verify'))
                ->setCancelUrl(route('reseller.wallet') . '?deposit=cancelled')
                ->setWebhookUrl(route('uddoktapay.ipn'));

            $response = $uddoktapay->checkout($checkoutRequest);
            if ($response->failed()) {
                Log::error('UddoktaPay Deposit Checkout Failed: ' . $response->message());
                return redirect()->route('reseller.deposit')->with('error', 'Payment initiation failed.');
            }
            return redirect($response->paymentURL());
        } catch (UddoktaPayException $e) {
            Log::error('UddoktaPay Deposit Error: ' . $e->getMessage());
            return redirect()->route('reseller.deposit')->with('error', 'Payment Error: ' . $e->getMessage());
        }
    }

    /**
     * Redirect user to UddoktaPay checkout page
     */
    public function checkout(Request $request, $order_id = null)
    {
        // 🔹 order_id দুইভাবে নেব — route param বা request থেকে
        $orderId = $order_id ?? $request->order_id;

        if(!$orderId){
            return redirect()->back()->with('error', 'Order ID missing for UddoktaPay.');
        }

        $order = Order::findOrFail($orderId);
        $shipping = Shipping::where('order_id', $order->id)->first();

        $fullName = $shipping->name ?? 'Customer';
        $email    = 'customer@example.com';

        if (GatewayPayment::isPaid($order)) {
            return redirect(OrderLink::url($order));
        }
        $amount = GatewayPayment::amountToPay($order);

        Log::info("UddoktaPay checkout for order {$order->id} with amount={$amount}");

        // উদ্যোক্তা পে ইনিশিয়ালাইজ
        $uddoktapay = $this->gateway();
        if (! $uddoktapay) {
            return redirect()->back()->with('error', 'UddoktaPay is not available right now.');
        }

        try {
            $checkoutRequest = CheckoutRequest::make()
                ->setFullName($fullName)
                ->setEmail($email)
                ->setAmount($amount) // ✅ এখন সঠিক এমাউন্ট যাবে
                ->addMetadata('order_id', $order->id)
                ->setRedirectUrl(route('uddoktapay.verify'))
                ->setCancelUrl(route('uddoktapay.cancel'))
                ->setWebhookUrl(route('uddoktapay.ipn'));

            $response = $uddoktapay->checkout($checkoutRequest);

            if ($response->failed()) {
                Log::error('UddoktaPay Checkout Failed: ' . $response->message());
                return redirect()->back()->with('error', 'Payment initiation failed.');
            }

            // ✅ gateway info আপডেট (Payment status is still pending)
            GatewayPayment::started($order, 'uddoktapay');

            return redirect($response->paymentURL());

        } catch (UddoktaPayException $e) {
            Log::error('UddoktaPay Checkout Error: ' . $e->getMessage());
            return redirect()->back()->with('error', "Payment Error: " . $e->getMessage());
        }
    }

    /**
     * Payment verification after returning from UddoktaPay
     */
    public function verify(Request $request)
    {
        $uddoktapay = $this->gateway();
        if (! $uddoktapay) {
            return redirect()->route('customer.account')->with('error', 'UddoktaPay is not available right now.');
        }

        try {
            $response = $uddoktapay->verify($request);
            $metadata = $response->metadata();

            // Reseller deposit
            if (isset($metadata['payment_type']) && $metadata['payment_type'] === 'deposit' && !empty($metadata['deposit_id'])) {
                return $this->handleDepositVerify($response);
            }

            $order_id = $metadata['order_id'] ?? null;
            $order    = Order::where('id', $order_id)->first();

            if (!$order) {
                return redirect()->route('customer.account')->with('error', 'Order not found.');
            }

            // ✅ পেমেন্ট সফল
            if ($response->success() && $this->count($order, $response)) {
                $payment = Payment::where('order_id', $order->id)->first();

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
                    $shipping = Shipping::where('order_id', $order->id)->first();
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
                            Log::error('Facebook CAPI Purchase event failed for order ' . $order->id . ': ' . $e->getMessage());
                        }
                    });
                } catch (\Exception $e) {
                    Log::error('Facebook CAPI setup failed for order ' . $order->id . ': ' . $e->getMessage());
                }

                return redirect(OrderLink::url($order))
                                 ->with('success', 'Payment Successful! Your digital downloads are ready.');
            }

            // Counted before (by the background message, or this page opened twice)
            if (GatewayPayment::isPaid($order)) {
                return redirect(OrderLink::url($order))->with('success', 'Payment Successful! Your digital downloads are ready.');
            }

            if ($response->success()) {
                return redirect(OrderLink::url($order))->with('error', 'Your payment is less than the order total. Please contact us.');
            }

            // ❌ ব্যর্থ পেমেন্ট
            if (! $response->pending()) {
                GatewayPayment::failed($order, 'uddoktapay');
            }

            return redirect(OrderLink::url($order))
                             ->with('error', $response->pending() ? 'Your payment is not confirmed yet.' : 'Payment Failed!');

        } catch (UddoktaPayException $e) {
            Log::error('UddoktaPay Verify Error: ' . $e->getMessage());
            return redirect()->route('customer.account')->with('error', "Verification Error: " . $e->getMessage());
        }
    }

    /**
     * If customer cancels payment
     */
    public function cancel()
    {
        return redirect()->route('customer.account')
                         ->with('error', 'Payment cancelled by user.');
    }

    /**
     * Handle reseller deposit verification
     */
    private function handleDepositVerify($response)
    {
        $metadata = $response->metadata();
        $depositId = $metadata['deposit_id'] ?? null;
        $deposit = \App\Models\ResellerDeposit::find($depositId);

        if (!$deposit || $deposit->status !== 'pending') {
            return redirect()->route('reseller.wallet')->with('error', 'Deposit not found or already processed.');
        }

        if ($response->success()) {
            $deposit->status = 'completed';
            $deposit->transaction_id = $response->transactionId();
            $deposit->save();

            $user = $deposit->user;
            $user->wallet_balance = ($user->wallet_balance ?? 0) + (float) $deposit->amount;
            $user->save();

            \App\Models\ResellerWalletTransaction::log(
                $user->id, 'deposit', (float) $deposit->amount,
                'ResellerDeposit', $deposit->id,
                'উদ্যোক্তা পে ডিপোজিট #' . $deposit->id
            );

            Log::info("Reseller deposit #{$deposit->id} completed. User #{$user->id} wallet +{$deposit->amount}");
            return redirect()->route('reseller.wallet')->with('success', 'ডিপোজিট সফল! আপনার ওয়ালেটে ৳' . number_format($deposit->amount, 2) . ' যোগ হয়েছে।');
        }

        if ($response->pending()) {
            return redirect()->route('reseller.wallet')->with('info', 'পেমেন্ট পেন্ডিং রয়েছে। এডমিন পেমেন্ট নিশ্চিত করলে আপনার ওয়ালেটে যোগ হবে।');
        }

        $deposit->status = 'failed';
        $deposit->save();
        return redirect()->route('reseller.wallet')->with('error', 'পেমেন্ট ব্যর্থ হয়েছে।');
    }

    /**
     * IPN (Instant Payment Notification)
     * Called automatically from UddoktaPay server after payment.
     */
    public function ipn(Request $request)
    {
        // The library's own ipn() cannot be used: it hands verify() a text instead of the request and always fails.
        $uddoktapay = $this->gateway();
        $key = (string) env('UDDOKTAPAY_API_KEY');
        if (! $uddoktapay || ! hash_equals($key, (string) $request->header('RT-UDDOKTAPAY-API-KEY'))) {
            Log::warning('UddoktaPay IPN refused: missing or wrong key', ['ip' => $request->ip()]);

            return response()->json(['received' => false], 403);
        }

        try {
            // Only the invoice number is taken from the message; the rest is asked from UddoktaPay.
            $response = $uddoktapay->verify($request);
        } catch (UddoktaPayException $e) {
            Log::error('UddoktaPay IPN Error: ' . $e->getMessage());

            return response()->json(['received' => false], 502);
        }
        $metadata = $response->metadata();

        // Reseller deposit: credited when the reseller comes back (handleDepositVerify), as before
        if (($metadata['payment_type'] ?? null) === 'deposit') {

            return response()->json(['received' => true]);
        }

        $order = $response->success() ? Order::find($metadata['order_id'] ?? null) : null;
        if ($order && $this->count($order, $response)) {
            Log::info("Order #{$order->id} marked as paid via IPN and digital downloads created.");
        }

        return response()->json(['received' => true]);
    }

    // =====================================
    // ⭐ DIGITAL DOWNLOAD CREATOR (HELPER)
    // =====================================
    private function createDigitalDownloads(Order $order)
    {
        // orderdetails + product রিলেশন লোড করি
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
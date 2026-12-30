<?php

namespace App\Services;

use App\Access\CustomerPhone;
use App\Models\Contact;
use App\Models\GeneralSetting;
use App\Models\ManualPaymentGateway;
use App\Models\Order;
use App\Models\Shipping;
use App\Models\SocialMedia;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class OrderReceipt
{
    public function data(Order $order): array
    {
        $manual = (bool) $order->is_manual_order;
        $order->loadMissing(['orderdetails.product', 'shipping', 'payment']);
        if (!$manual) {
            $order->loadMissing(['orderdetails.color', 'orderdetails.size', 'shipping.thana', 'shipping.district', 'customer']);
        }

        $shipping = $order->shipping;
        $settings = GeneralSetting::where('status', 1)->first();
        $contact = Contact::where('status', 1)->first();
        $layout = ReceiptLayout::build($order, $settings);
        $delivery = (float) $order->shipping_charge;
        $discount = (float) $order->discount;
        $subtotal = (float) $order->orderdetails->sum(fn ($line) => $line->sale_price * $line->qty);
        $total = (float) ($order->amount ?? max(0, $subtotal - $discount + $delivery));
        $summary = [];

        if (!$manual || $delivery > 0 || $discount > 0) {
            $summary['Subtotal'] = $subtotal;
        }
        if ($delivery > 0) {
            $summary['Delivery'] = $delivery;
        }
        foreach (self::discounts($order) as $label => $amount) {
            $summary[$label] = -$amount;
        }

        $qrDestination = $manual && $order->public_token
            ? route('manual.invoice.verify', $order->public_token)
            : route('customer.order_track');
        $phone = $manual
            ? ($order->manual_customer_phone ?: $shipping?->phone)
            : ($shipping?->phone ?: $order->customer?->phone);

        return [
            'order' => $order,
            'manual' => $manual,
            'invoice' => $order->invoice_number ?: $order->invoice_id,
            'date' => $order->created_at?->format('d/m/Y'),
            'customerName' => $manual
                ? ($order->manual_customer_name ?: $shipping?->name)
                : ($shipping?->name ?: $order->customer?->name),
            'customerPhone' => CustomerPhone::show($phone),
            'customerAddress' => $manual
                ? ($order->manual_customer_address ?: $shipping?->address)
                : $this->shippingAddress($shipping),
            'cancelled' => (int) $order->order_status === InventoryService::CANCEL_STATUS,
            'summary' => $summary,
            'total' => $total,
            'payment' => $manual ? null : $this->websitePayment($order),
            'receipt' => $layout,
            'brandName' => $settings?->name ?: config('app.name'),
            'facebook' => $this->facebookHandle(),
            'whatsapp' => $contact?->phone ?: ($manual ? CustomerPhone::show($phone) : null),
            'qrDestination' => $qrDestination,
            'qrCaption' => $manual && $order->public_token ? 'Scan to verify' : 'Scan to track',
            'qrUrl' => 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&margin=2&data=' . urlencode($qrDestination),
            'logoPath' => $settings?->dark_logo,
            'logoUrl' => $settings?->dark_logo ? asset($settings->dark_logo) : null,
            'facebookIconUrl' => $this->localAssetDataUri('public/frontEnd/images/facebook-f-brands.png'),
            'whatsappIconUrl' => $this->localAssetDataUri('public/frontEnd/images/whatsapp-brands.png'),
            'receiptFontUrl' => asset('frontEnd/fonts/Potro-Sans-Bangla-Regular.ttf'),
            'receiptBoldFontUrl' => asset('frontEnd/fonts/Potro-Sans-Bangla-Bold.ttf'),
        ];
    }

    public static function discounts(Order $order): array
    {
        if (!$order->supportsWebsiteReceipt()) {
            return (float) $order->discount > 0 ? ['Discount' => (float) $order->discount] : [];
        }

        $itemDiscount = $order->orderdetails->sum(fn ($line) => $line->websiteLineDiscount());

        return array_filter([
            'Item Discount' => $itemDiscount,
            'Order Discount' => $order->websiteOrderDiscount($itemDiscount),
            'Reward Discount' => (float) $order->reward_discount_amount,
        ], fn ($amount) => $amount > 0);
    }

    public function download(Order $order): Response
    {
        $data = $this->data($order);
        $data['logoUrl'] = $this->localAssetDataUri($data['logoPath']) ?? $data['logoUrl'];
        $data['qrUrl'] = $this->qrDataUri($data['qrUrl']);
        $data['receiptFontUrl'] = $this->localAssetDataUri('public/frontEnd/fonts/Potro-Sans-Bangla-Regular.ttf') ?? $data['receiptFontUrl'];
        $data['receiptBoldFontUrl'] = $this->localAssetDataUri('public/frontEnd/fonts/Potro-Sans-Bangla-Bold.ttf') ?? $data['receiptBoldFontUrl'];
        $data['pdf'] = true;
        $pdfStorage = storage_path('app/dompdf');
        File::ensureDirectoryExists($pdfStorage . '/fonts');

        return Pdf::loadView('backEnd.receipts.standalone', $data)
            ->setPaper('a4', 'portrait')
            ->setOption('isRemoteEnabled', true)
            ->setOption('tempDir', $pdfStorage)
            ->setOption('fontDir', $pdfStorage . '/fonts')
            ->setOption('fontCache', $pdfStorage . '/fonts')
            ->setOption('defaultFont', 'DejaVu Sans')
            ->download('Receipt-' . $data['invoice'] . '.pdf');
    }

    private function shippingAddress(?Shipping $shipping): string
    {
        $parts = preg_split('/[,\r\n]+/u', implode(', ', [
            $shipping?->address,
            $shipping?->area,
            $shipping?->thana?->name,
            $shipping?->district?->name,
            $shipping?->post_code,
        ]));
        $parts = collect($parts)->map(fn ($part) => trim($part))->filter()->unique(fn ($part) => mb_strtolower($part));

        return $parts->implode(', ');
    }

    private function websitePayment(Order $order): array
    {
        $state = OrderPaymentService::receivedState($order);
        $method = strtolower(trim((string) $state['method']));

        $gatewayId = ManualPaymentGateway::manualIdFromPaymentMethod($method);
        $methodLabel = $gatewayId === null
            ? ReceiptLayout::methodLabel($method)
            : (ManualPaymentGateway::find($gatewayId)?->title ?: 'Manual payment');

        return [
            'paid' => $state['paid'],
            'due' => $state['due'],
            'method' => $methodLabel,
        ];
    }

    /** "/page-name" from the shop's Facebook link in Social Media settings, or null when there is none. */
    private function facebookHandle(): ?string
    {
        $link = SocialMedia::where('status', 1)->where('link', 'like', '%facebook.com/%')->value('link');
        $path = $link ? trim((string) parse_url($link, PHP_URL_PATH), '/') : '';

        return $path !== '' ? '/' . $path : null;
    }

    private function localAssetDataUri(?string $path): ?string
    {
        if (!$path || filter_var($path, FILTER_VALIDATE_URL)) {
            return null;
        }

        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        $publicRelative = preg_replace('#^public/#', '', $normalized);
        foreach (array_unique([base_path($normalized), public_path($publicRelative)]) as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                $mime = mime_content_type($candidate) ?: 'image/png';
                if (! preg_match('~^(image|font)/|font~', $mime)) {
                    return null; // never put another kind of file (such as .env) into a receipt
                }

                return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($candidate));
            }
        }

        return null;
    }

    private function qrDataUri(string $url): ?string
    {
        try {
            $response = Http::timeout(10)->get($url);
            if ($response->successful() && str_starts_with($response->body(), "\x89PNG\r\n\x1a\n")) {
                return 'data:image/png;base64,' . base64_encode($response->body());
            }
        } catch (ConnectionException) {
            return null;
        }

        return null;
    }
}

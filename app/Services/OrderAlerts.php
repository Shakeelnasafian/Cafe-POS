<?php

namespace App\Services;

use App\Models\OnlineOrder;
use App\Models\Setting;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Emails each new online order to the cafe through Brevo.
 *
 * The scheduler calls this every minute, apart from the customer's request, so a slow or broken mail service
 * can never delay or lose an order. An email that fails is tried again every minute for two hours.
 */
class OrderAlerts
{
    private const PROBLEM = 'order-alerts-problem';

    public static function isOn(): bool
    {
        return filled(Setting::read('alert_email')) && filled(Setting::secret('brevo_key'));
    }

    /** What went wrong the last time, until an email gets through again. */
    public static function problem(): ?string
    {
        return Cache::get(self::PROBLEM);
    }

    /** The address emails come from. Brevo must know this address or its domain. */
    public static function sender(): string
    {
        return Setting::read('alert_from') ?: 'orders@'.parse_url(config('app.url'), PHP_URL_HOST);
    }

    public function sendWaiting(): void
    {
        if (! self::isOn()) {
            return;
        }
        // Newest first, so one order that cannot be sent never holds up the ones after it.
        $orders = OnlineOrder::whereNull('emailed_at')->where('created_at', '>=', now()->subHours(2))->latest('id')->limit(20)->get();
        foreach ($orders as $order) {
            try {
                $this->send(sprintf('New order %s: Rs %s, %s', $order->number(), number_format($order->total), $order->type), view('emails.new-order', ['order' => $order])->render());
            } catch (Throwable $e) {
                // The next minute tries again. Logged once, not every minute.
                if (self::problem() !== $e->getMessage()) {
                    Log::warning('New order email not sent: '.$e->getMessage());
                }
                Cache::forever(self::PROBLEM, $e->getMessage());

                return;
            }
            $order->update(['emailed_at' => now()]);
        }
    }

    public function sendTest(): void
    {
        $this->send('Test email from '.Setting::read('business_name'), '<p>Order emails are working. Each new online order will arrive here.</p>');
    }

    /** @throws RuntimeException with a message for the staff */
    private function send(string $subject, string $html): void
    {
        try {
            Http::withHeaders(['api-key' => Setting::secret('brevo_key')])->acceptJson()->connectTimeout(5)->timeout(15)
                ->post(config('services.brevo.url').'/v3/smtp/email', [
                    'sender' => ['name' => Setting::read('business_name'), 'email' => self::sender()],
                    'to' => [['email' => Setting::read('alert_email')]],
                    'subject' => $subject,
                    'htmlContent' => $html,
                ])->throw();
        } catch (RequestException $e) {
            throw new RuntimeException('Brevo refused the email: '.($e->response->json('message') ?: 'error '.$e->response->status()), previous: $e);
        } catch (Throwable $e) {
            throw new RuntimeException('Brevo could not be reached.', previous: $e);
        }
        Cache::forget(self::PROBLEM);
    }
}

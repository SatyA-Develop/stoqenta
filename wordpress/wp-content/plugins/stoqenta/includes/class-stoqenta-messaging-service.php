<?php

declare(strict_types=1);

namespace Stoqenta\Core;

final class Messaging_Service
{
    public function configured(string $channel = 'sms'): bool
    {
        if ('' === $this->account_sid() || '' === $this->auth_token()) {
            return false;
        }
        return 'whatsapp' === $channel ? '' !== $this->whatsapp_from() : '' !== $this->sms_from();
    }

    public function mode(): string
    {
        return $this->setting('mode', 'disabled');
    }

    public function masked_account_sid(): string
    {
        $sid = $this->account_sid();
        if ('' === $sid) {
            return 'Not saved';
        }
        return substr($sid, 0, 8) . '••••' . substr($sid, -4);
    }

    public function setting(string $key, string $default = ''): string
    {
        return trim((string) get_option('stoqenta_twilio_' . $key, $default));
    }

    public function auth_token_saved(): bool
    {
        return '' !== $this->auth_token();
    }

    /** @return array<string,bool> */
    public function enabled_notices(): array
    {
        return array(
            'low_stock' => '1' === $this->setting('notice_low_stock', '1'),
            'daily_summary' => '1' === $this->setting('notice_daily_summary', '1'),
            'udhari' => '1' === $this->setting('notice_udhari', '1'),
            'payment' => '1' === $this->setting('notice_payment', '1'),
        );
    }

    public function send_sms(string $to, string $message): array
    {
        return $this->send('sms', $to, $message);
    }

    public function send_whatsapp(string $to, string $message): array
    {
        return $this->send('whatsapp', $to, $message);
    }

    /** @return array<string,mixed> */
    private function send(string $channel, string $to, string $message): array
    {
        if ('enabled' !== $this->mode()) {
            throw new \RuntimeException('messaging_disabled');
        }
        if (! $this->configured($channel)) {
            throw new \RuntimeException('messaging_not_configured');
        }

        $from = 'whatsapp' === $channel ? $this->whatsapp_from() : $this->sms_from();
        $to_value = 'whatsapp' === $channel ? $this->whatsapp_number($to) : $this->plain_number($to);
        $url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($this->account_sid()) . '/Messages.json';

        $response = wp_remote_post($url, array(
            'timeout' => 15,
            'headers' => array(
                'Authorization' => 'Basic ' . base64_encode($this->account_sid() . ':' . $this->auth_token()),
            ),
            'body' => array(
                'From' => $from,
                'To' => $to_value,
                'Body' => $message,
            ),
        ));

        if (is_wp_error($response)) {
            throw new \RuntimeException($response->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300) {
            throw new \RuntimeException(is_array($body) && isset($body['message']) ? (string) $body['message'] : 'twilio_send_failed');
        }

        return is_array($body) ? $body : array('status' => 'sent');
    }

    private function account_sid(): string
    {
        return $this->credential('STOQENTA_TWILIO_ACCOUNT_SID', 'account_sid');
    }

    private function auth_token(): string
    {
        return $this->credential('STOQENTA_TWILIO_AUTH_TOKEN', 'auth_token');
    }

    private function sms_from(): string
    {
        return $this->setting('sms_from');
    }

    private function whatsapp_from(): string
    {
        $value = $this->setting('whatsapp_from');
        return '' === $value ? '' : $this->whatsapp_number($value);
    }

    private function credential(string $environment_key, string $option_suffix): string
    {
        $environment_value = trim((string) getenv($environment_key));
        return '' !== $environment_value ? $environment_value : $this->setting($option_suffix);
    }

    private function plain_number(string $value): string
    {
        $value = trim($value);
        return preg_replace('/[^+0-9]/', '', $value) ?: $value;
    }

    private function whatsapp_number(string $value): string
    {
        $value = trim($value);
        if (str_starts_with($value, 'whatsapp:')) {
            return $value;
        }
        return 'whatsapp:' . $this->plain_number($value);
    }
}

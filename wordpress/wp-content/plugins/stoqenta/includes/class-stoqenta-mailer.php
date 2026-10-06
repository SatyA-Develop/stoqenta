<?php

declare(strict_types=1);

namespace Stoqenta\Core;

final class Mailer
{
    public function boot(): void
    {
        add_filter('wp_mail_from', array($this, 'from_email'));
        add_filter('wp_mail_from_name', array($this, 'from_name'));
        add_action('phpmailer_init', array($this, 'configure_smtp'));
    }

    public function from_email(string $from): string
    {
        return $this->setting('from_email', 'support@stoqenta.com');
    }

    public function from_name(string $name): string
    {
        return $this->setting('from_name', 'Stoqenta');
    }

    public function configure_smtp(object $phpmailer): void
    {
        if (! $this->configured()) {
            return;
        }

        if (method_exists($phpmailer, 'isSMTP')) {
            $phpmailer->isSMTP();
        }

        $phpmailer->Host = $this->setting('host', 'smtp.zoho.in');
        $phpmailer->Port = (int) $this->setting('port', '465');
        $phpmailer->SMTPAuth = true;
        $phpmailer->Username = $this->setting('username', $this->from_email(''));
        $phpmailer->Password = $this->password();
        $phpmailer->SMTPSecure = $this->setting('encryption', 'ssl');

        if (method_exists($phpmailer, 'setFrom')) {
            $phpmailer->setFrom($this->from_email(''), $this->from_name(''), false);
        }
    }

    public function configured(): bool
    {
        return $this->from_email('') !== '' && $this->password() !== '';
    }

    public function setting(string $key, string $default = ''): string
    {
        $value = (string) get_option('stoqenta_smtp_' . $key, $default);
        return $value !== '' ? $value : $default;
    }

    public function password(): string
    {
        return (string) get_option('stoqenta_smtp_password', '');
    }
}

<?php

namespace App\Services\Messaging;

use App\Enums\SendFailure;

/**
 * Decides what a failed send means, from Meta's error code
 * (config/messaging.php → errors) or the network error.
 */
final class ErrorClassifier
{
    private const GROUPS = [
        'transient' => SendFailure::Transient,
        'opted_out' => SendFailure::OptedOut,
        'recipient_limit' => SendFailure::RecipientLimit,
        'unreachable' => SendFailure::Unreachable,
        'template' => SendFailure::Template,
        'account' => SendFailure::Account,
    ];

    /*
     | cURL errors raised before the request could reach Meta (name lookup,
     | connection refused, TLS handshake): safe to try again. Anything else -
     | a timeout or a cut connection after the request left - may have been
     | delivered, so it is "unknown" and never sent again automatically.
     */
    private const BEFORE_SENDING = [5, 6, 7, 35, 45, 60, 77];

    public function classify(?int $code, ?int $httpStatus = null): SendFailure
    {
        if ($code !== null) {
            foreach (self::GROUPS as $key => $failure) {
                if (in_array($code, array_map('intval', (array) config("messaging.errors.{$key}", [])), true)) {
                    return $failure;
                }
            }
        }

        if ($httpStatus !== null && ($httpStatus >= 500 || $httpStatus === 429)) {
            return SendFailure::Transient;
        }

        return SendFailure::Permanent;
    }

    public function networkFailure(string $message): SendFailure
    {
        if (preg_match('/cURL error (\d+)/i', $message, $match)) {
            $errno = (int) $match[1];

            if (in_array($errno, self::BEFORE_SENDING, true)) {
                return SendFailure::Transient;
            }

            // Error 28 while still connecting (no request sent yet).
            if ($errno === 28 && preg_match('/(Connection|Resolving) timed out/i', $message)) {
                return SendFailure::Transient;
            }
        }

        return SendFailure::Unknown;
    }
}

<?php

namespace Tests\Unit\Messaging;

use App\Enums\SendFailure;
use App\Services\Messaging\ErrorClassifier;
use Tests\TestCase;

/** What Meta's error codes mean for a send (config/messaging.php → errors). */
class ErrorClassifierTest extends TestCase
{
    private function classifier(): ErrorClassifier
    {
        return new ErrorClassifier();
    }

    public function test_rate_limit_and_server_errors_are_retried(): void
    {
        $this->assertSame(SendFailure::Transient, $this->classifier()->classify(130429));
        $this->assertSame(SendFailure::Transient, $this->classifier()->classify(null, 500));
        $this->assertSame(SendFailure::Transient, $this->classifier()->classify(null, 429));
    }

    public function test_a_recipient_who_stopped_marketing_messages(): void
    {
        $this->assertSame(SendFailure::OptedOut, $this->classifier()->classify(131050));
    }

    public function test_per_recipient_limits_are_not_retried(): void
    {
        $this->assertSame(SendFailure::RecipientLimit, $this->classifier()->classify(131049));
        $this->assertSame(SendFailure::RecipientLimit, $this->classifier()->classify(131056));
        $this->assertFalse($this->classifier()->classify(131049)->isRetryable());
    }

    public function test_unreachable_template_and_account_errors(): void
    {
        $this->assertSame(SendFailure::Unreachable, $this->classifier()->classify(131026));
        $this->assertSame(SendFailure::Template, $this->classifier()->classify(132001));
        $this->assertSame(SendFailure::Account, $this->classifier()->classify(190));
        $this->assertSame(SendFailure::Account, $this->classifier()->classify(131031));
    }

    public function test_an_unknown_code_fails_only_that_message(): void
    {
        $this->assertSame(SendFailure::Permanent, $this->classifier()->classify(999999, 400));
        $this->assertSame(SendFailure::Permanent, $this->classifier()->classify(null, 400));
    }

    public function test_a_failure_before_the_request_left_is_retried_a_cut_connection_is_not(): void
    {
        $this->assertSame(
            SendFailure::Transient,
            $this->classifier()->networkFailure('cURL error 7: Failed to connect to graph.facebook.com port 443'),
        );

        $this->assertSame(
            SendFailure::Transient,
            $this->classifier()->networkFailure('cURL error 28: Connection timed out after 5001 milliseconds'),
        );

        // The request may already have reached Meta: never sent again by itself.
        $this->assertSame(
            SendFailure::Unknown,
            $this->classifier()->networkFailure('cURL error 28: Operation timed out after 20000 milliseconds with 0 bytes received'),
        );

        $this->assertSame(SendFailure::Unknown, $this->classifier()->networkFailure('cURL error 56: Recv failure'));
    }
}

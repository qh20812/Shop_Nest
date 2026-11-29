<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Raised when a promotion cannot be applied to the current checkout.
 *
 * The reason is a stable machine key so the client can translate it with the
 * same copy used by the promotion picker instead of showing a raw message.
 */
class PromotionEligibilityException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message = 'This promotion is not available for this order.',
    ) {
        parent::__construct($message);
    }
}

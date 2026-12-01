<?php

namespace App\Domain\Social\Exceptions;

use RuntimeException;

/** The OAuth state payload failed validation (tampered, expired, reused, wrong owner). */
final class InvalidSocialStateException extends RuntimeException
{
    //
}

<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Throw this ONLY when a supplier clearly said "no" and nothing was created.
 * Any other error (timeout, 500, broken JSON) is treated as UNCERTAIN.
 */
class ProviderRejectedException extends RuntimeException {}

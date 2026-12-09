<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An expected "you cannot do that" situation (low balance, expired fare...).
 * bootstrap/app.php turns it into a friendly message instead of an error page.
 */
class BusinessException extends RuntimeException {}

<?php

namespace App\Exceptions;

use RuntimeException;

/** A user-correctable business-rule failure (safe to show verbatim). */
class DomainError extends RuntimeException {}

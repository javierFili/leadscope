<?php

namespace App\Modules\Assessments\Domain\Exceptions;

use RuntimeException;

/** Politeness limits: per-assessment request budget or per-domain rate limit reached. */
class RequestBudgetExceededException extends RuntimeException {}

<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor;

use RuntimeException;

final class TwoFactorAttemptsExceeded extends RuntimeException
{

}

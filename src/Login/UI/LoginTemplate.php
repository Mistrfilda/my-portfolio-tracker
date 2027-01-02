<?php

declare(strict_types = 1);

namespace App\Login\UI;

use App\UI\Base\BasePresenterTemplate;

class LoginTemplate extends BasePresenterTemplate
{

	public string|null $heading;

	public bool $useFullHeight;

	public bool $twoFactorPending;

	public bool $verificationExpired;

	public int $trustedDeviceDays;

	public bool $secureConnection;

}

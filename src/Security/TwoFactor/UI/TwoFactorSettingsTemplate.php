<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor\UI;

use App\Security\TwoFactor\TrustedDeviceInfo;
use App\UI\Base\BaseAdminPresenterTemplate;
use Mistrfilda\Datetime\Types\ImmutableDateTime;

class TwoFactorSettingsTemplate extends BaseAdminPresenterTemplate
{

	public ImmutableDateTime|null $enabledAt = null;

	public string|null $totpSecret = null;

	public string|null $qrCode = null;

	/** @var list<string> */
	public array $recoveryCodes = [];

	/** @var list<TrustedDeviceInfo> */
	public array $trustedDevices = [];

	public bool $showTrustedDevices = false;

	public int $challengeExpirationMinutes;

	public bool $secureConnection;

}

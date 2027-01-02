<?php

declare(strict_types = 1);

namespace App\Security\TwoFactor\UI;

use App\Security\TwoFactor\TotpKeyException;
use App\Security\TwoFactor\TotpService;
use App\Security\TwoFactor\TwoFactorAuthenticationFacade;
use App\Security\TwoFactor\TwoFactorAuthenticationRepository;
use App\UI\Base\BaseAdminPresenter;
use App\UI\Control\Form\AdminForm;
use App\UI\FlashMessage\FlashMessageType;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use SensitiveParameter;

/**
 * @property-read TwoFactorSettingsTemplate $template
 */
class TwoFactorSettingsPresenter extends BaseAdminPresenter
{

	public function __construct(
		private TwoFactorFormFactory $forms,
		private TwoFactorAuthenticationRepository $repository,
		private TwoFactorAuthenticationFacade $authentication,
		private TotpService $totp,
	)
	{
		parent::__construct();
	}

	public function startup(): void
	{
		if (!$this->twoFactorConfig->enabled) {
			$this->error();
		}

		// Avoid saving submitted credentials in a login backlink when the session has expired.
		if ($this->getRequest()->isMethod('POST') && !$this->currentAppAdminGetter->isLoggedIn()) {
			$this->redirect('Login:default');
		}

		parent::startup();
		$this->getHttpResponse()->setHeader('Cache-Control', 'private, no-store');
		$this->getHttpResponse()->setHeader('Referrer-Policy', 'no-referrer');
		$this->getHttpResponse()->setHeader('X-Frame-Options', 'DENY');
	}

	public function renderDefault(): void
	{
		$this->template->heading = 'Zabezpečení';
		$this->template->challengeExpirationMinutes = $this->twoFactorConfig->challengeExpirationMinutes;
		$this->template->secureConnection = $this->getHttpRequest()->isSecured();
		$account = $this->currentAppAdminGetter->getAppAdmin();
		$this->template->enabledAt = $this->repository->findForAccount($account)?->getEnabledAt();
		if ($this->template->enabledAt !== null) {
			return;
		}

		try {
			$secret = $this->authentication->pendingSecret($account);
		} catch (TotpKeyException) {
			$this->flashMessage('Párování nelze načíst. Zkontrolujte šifrovací klíč TOTP.', FlashMessageType::DANGER);
			return;
		}

		if ($secret !== null) {
			$writer = new Writer(new ImageRenderer(new RendererStyle(320), new SvgImageBackEnd()));
			$uri = $this->totp->provisioningUri($secret, $account->getUsername());
			$this->template->qrCode = base64_encode($writer->writeString($uri));
			$this->template->totpSecret = $secret;
		} elseif ($this['confirmForm']->isSubmitted() !== false) {
			$this->flashMessage('Čas pro spárování vypršel. Začněte znovu.', FlashMessageType::WARNING);
		}
	}

	protected function createComponentBeginForm(): AdminForm
	{
		return $this->forms->createBegin(fn () => $this->redirect('this'));
	}

	protected function createComponentConfirmForm(): AdminForm
	{
		return $this->forms->createConfirm($this->showRecoveryCodes(...));
	}

	protected function createComponentCancelForm(): AdminForm
	{
		return $this->forms->createCancel(fn () => $this->redirect('this'));
	}

	protected function createComponentRegenerateForm(): AdminForm
	{
		return $this->forms->createRegenerate($this->showRecoveryCodes(...));
	}

	protected function createComponentDisableForm(): AdminForm
	{
		return $this->forms->createDisable(function (): void {
			$this->flashMessage('TOTP bylo vypnuto a záložní kódy byly zrušeny.', FlashMessageType::SUCCESS);
			$this->redirect('this');
		});
	}

	/** @param list<string> $codes */
	private function showRecoveryCodes(#[SensitiveParameter] array $codes): void
	{
		// Plaintext recovery codes exist only in the successful POST response.
		$this->template->recoveryCodes = $codes;
	}

}

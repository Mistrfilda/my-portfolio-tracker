<?php

declare(strict_types = 1);

namespace App\Login\UI;

use App\Login\UI\Form\LoginFormFactory;
use App\Security\TwoFactor\TwoFactorConfig;
use App\Security\TwoFactor\TwoFactorLogin;
use App\UI\Base\BaseFrontPresenter;
use App\UI\Control\Form\AdminForm;
use Nette\Application\Attributes\Persistent;

/** @property-read LoginTemplate $template */
class LoginPresenter extends BaseFrontPresenter
{

	#[Persistent]
	public string $backlink = '';

	public function __construct(
		private LoginFormFactory $loginFormFactory,
		private TwoFactorLogin $twoFactorLogin,
		private TwoFactorConfig $config,
	)
	{
		parent::__construct();
	}

	public function startup(): void
	{
		parent::startup();
		$this->useFullHeight = true;
		$this->getHttpResponse()->setHeader('Cache-Control', 'private, no-store');
		$this->getHttpResponse()->setHeader('Referrer-Policy', 'no-referrer');
		$this->getHttpResponse()->setHeader('X-Frame-Options', 'DENY');
		if ($this->currentAppAdminGetter->isLoggedIn()) {
			$this->redirect('Dashboard:default');
		}
	}

	public function renderDefault(): void
	{
		$this->template->twoFactorPending = $this->twoFactorLogin->isPending();
		$this->template->verificationExpired = !$this->template->twoFactorPending && $this['verificationForm']->isSubmitted() !== false;
		$this->template->trustedDeviceDays = $this->config->trustedDeviceDays;
		$this->template->secureConnection = $this->getHttpRequest()->isSecured();
	}

	protected function createComponentLoginForm(): AdminForm
	{
		return $this->loginFormFactory->create($this->afterLogin(...), fn () => $this->redirect('this'));
	}

	protected function createComponentVerificationForm(): AdminForm
	{
		return $this->loginFormFactory->createVerification($this->afterLogin(...));
	}

	protected function createComponentCancelForm(): AdminForm
	{
		return $this->loginFormFactory->createCancel(fn () => $this->redirect('this'));
	}

	private function afterLogin(): void
	{
		$this->restoreRequest($this->backlink);
		$this->redirect('Dashboard:default');
	}

}

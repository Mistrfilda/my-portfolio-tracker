<?php

declare(strict_types = 1);

namespace App\System\UI\Control;

use App\System\SystemValueResolveFacade;
use App\UI\Base\BaseControl;
use function assert;

class SystemValueControl extends BaseControl
{

	public function __construct(
		private SystemValueResolveFacade $systemValueResolveFacade,
	)
	{
	}

	public function render(): void
	{
		$template = $this->createTemplate(SystemValueControlTemplate::class);
		assert($template instanceof SystemValueControlTemplate);
		$template->overview = $this->systemValueResolveFacade->getOverview();
		$template->setFile(__DIR__ . '/SystemValueControl.latte');
		$template->render();
	}

}

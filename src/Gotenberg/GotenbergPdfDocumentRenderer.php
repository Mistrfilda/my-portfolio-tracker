<?php

declare(strict_types = 1);

namespace App\Gotenberg;

use App\UI\Extension\Vite\ViteAssetsFactory;
use Latte\Engine;

class GotenbergPdfDocumentRenderer
{

	private Engine $latte;

	public function __construct(private readonly ViteAssetsFactory $viteAssetsFactory)
	{
		$this->latte = new Engine();
	}

	/**
	 * @param string $trustedHtmlFragment HTML rendered by an application Latte template.
	 */
	public function render(string $title, string $trustedHtmlFragment): string
	{
		return $this->latte->renderToString(
			__DIR__ . '/pdfDocument.latte',
			[
				'title' => $title,
				'stylesheet' => $this->viteAssetsFactory->getCssContents('assets/app.ts'),
				'trustedHtmlFragment' => $trustedHtmlFragment,
			],
		);
	}

}

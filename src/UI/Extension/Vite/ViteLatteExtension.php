<?php

declare(strict_types = 1);

namespace App\UI\Extension\Vite;

use Latte\Extension;

final class ViteLatteExtension extends Extension
{

	public function __construct(private readonly ViteAssetsFactory $assetLocator)
	{
	}

	/**
	 * @inheritDoc
	 */
	public function getTags(): array
	{
		return [
			'viteJs' => [ViteAssetNode::class, 'create'],
			'viteCss' => [ViteAssetNode::class, 'create'],
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getProviders(): array
	{
		return [
			'viteAssets' => $this->assetLocator,
		];
	}

}

<?php

declare(strict_types = 1);

namespace App\UI\Extension\Vite;

use App\Utils\PublicDirPathGetter;
use App\Utils\TypeValidator;
use Nette\Utils\FileSystem;
use Nette\Utils\Html;
use Nette\Utils\Json;
use function array_keys;
use function implode;
use function preg_match;
use function sprintf;
use function str_ends_with;

class ViteAssetsFactory
{

	private const string BUILD_PATH = '/build/admin/';

	/** @var array<mixed>|null */
	private array|null $manifest = null;

	public function __construct(private readonly PublicDirPathGetter $paths)
	{
	}

	public function getCssAssets(string $entryName): string
	{
		$links = [];
		foreach ($this->getCssFiles($entryName) as $file) {
			$links[] = Html::el('link')->addAttributes([
				'rel' => 'stylesheet',
				'href' => $this->paths->getBasePath() . self::BUILD_PATH . $file,
			])->render();
		}

		return implode('', $links);
	}

	public function getCssContents(string $entryName): string
	{
		$styles = [];
		foreach ($this->getCssFiles($entryName) as $file) {
			$styles[] = FileSystem::read($this->paths->getWwwDir() . self::BUILD_PATH . $file);
		}

		return implode("\n", $styles);
	}

	public function getJsAssets(string $entryName): string
	{
		$file = $this->assetFile($this->getChunk($entryName)['file'] ?? null, '.js');

		return Html::el('script')->addAttributes([
			'type' => 'module',
			'src' => $this->paths->getBasePath() . self::BUILD_PATH . $file,
		])->render();
	}

	/**
	 * @return list<string>
	 */
	private function getCssFiles(string $entryName): array
	{
		$visited = [];
		$files = [];
		$this->collectCss($entryName, $visited, $files);
		if ($files === []) {
			throw new ViteException(sprintf('Missing CSS for Vite entry %s', $entryName));
		}

		return array_keys($files);
	}

	/**
	 * @param array<string, true> $visited
	 * @param array<string, true> $files
	 */
	private function collectCss(string $name, array &$visited, array &$files): void
	{
		if (isset($visited[$name])) {
			return;
		}

		$visited[$name] = true;
		$chunk = $this->getChunk($name);
		foreach (TypeValidator::validateArray($chunk['css'] ?? []) as $file) {
			$files[$this->assetFile($file, '.css')] = true;
		}

		foreach (TypeValidator::validateArray($chunk['imports'] ?? []) as $import) {
			$this->collectCss(TypeValidator::validateString($import), $visited, $files);
		}
	}

	/**
	 * @return array<mixed>
	 */
	private function getChunk(string $name): array
	{
		$this->manifest ??= TypeValidator::validateArray(Json::decode(
			FileSystem::read($this->paths->getWwwDir() . self::BUILD_PATH . '.vite/manifest.json'),
			true,
		));

		if (!isset($this->manifest[$name])) {
			throw new ViteException(sprintf('Unknown Vite manifest entry %s', $name));
		}

		return TypeValidator::validateArray($this->manifest[$name]);
	}

	private function assetFile(mixed $value, string $extension): string
	{
		$file = TypeValidator::validateString($value);
		if (!str_ends_with($file, $extension) || preg_match('~^(?:[\w-]+/)*[\w.-]+$~D', $file) !== 1) {
			throw new ViteException(sprintf('Invalid Vite asset path %s', $file));
		}

		return $file;
	}

}

<?php

declare(strict_types = 1);

namespace App\Test\Unit\UI\Extension\Vite;

use App\UI\Extension\Vite\ViteAssetsFactory;
use App\UI\Extension\Vite\ViteException;
use App\UI\Extension\Vite\ViteLatteExtension;
use App\Utils\PublicDirPathGetter;
use Latte\Engine;
use Latte\Loaders\StringLoader;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use PHPUnit\Framework\TestCase;
use function bin2hex;
use function random_bytes;
use function sys_get_temp_dir;

class ViteAssetsFactoryTest extends TestCase
{

	private string $wwwDir;

	private string $buildDir;

	protected function setUp(): void
	{
		$this->wwwDir = sys_get_temp_dir() . '/vite-assets-' . bin2hex(random_bytes(8));
		$this->buildDir = $this->wwwDir . '/build/admin';
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->wwwDir);
	}

	public function testLatteTagsUseTheApplicationBasePathAndModuleScript(): void
	{
		$factory = $this->createFactory([
			'assets/app.ts' => [
				'file' => 'assets/admin-abc.js',
				'css' => ['assets/admin-def.css'],
			],
		], new UrlScript('https://localhost/tracker/www/login/', '/tracker/www/index.php'));

		$engine = new Engine();
		$engine->setLoader(new StringLoader());
		$engine->addExtension(new ViteLatteExtension($factory));

		self::assertSame(
			'<link rel="stylesheet" href="/tracker/www/build/admin/assets/admin-def.css">'
			. '<script type="module" src="/tracker/www/build/admin/assets/admin-abc.js"></script>',
			$engine->renderToString("{viteCss 'assets/app.ts'}{viteJs 'assets/app.ts'}"),
		);
	}

	public function testWebAndPdfIncludeStaticStylesOnceInManifestOrder(): void
	{
		$factory = $this->createFactory([
			'assets/app.ts' => [
				'file' => 'assets/admin-abc.js',
				'css' => ['assets/admin-def.css'],
				'imports' => ['_shared.js', '_base.js'],
				'dynamicImports' => ['assets/lazy.ts'],
			],
			'_shared.js' => [
				'css' => ['assets/admin-def.css', 'assets/shared-ghi.css'],
				'imports' => ['_base.js'],
			],
			'_base.js' => [
				'css' => ['assets/base-jkl.css'],
				'imports' => ['_shared.js'],
			],
			'assets/lazy.ts' => ['css' => ['assets/lazy.css']],
		]);
		FileSystem::write($this->buildDir . '/assets/admin-def.css', '.admin {}');
		FileSystem::write($this->buildDir . '/assets/shared-ghi.css', '.shared {}');
		FileSystem::write($this->buildDir . '/assets/base-jkl.css', '.base {}');

		self::assertSame(
			'<link rel="stylesheet" href="/build/admin/assets/admin-def.css">'
			. '<link rel="stylesheet" href="/build/admin/assets/shared-ghi.css">'
			. '<link rel="stylesheet" href="/build/admin/assets/base-jkl.css">',
			$factory->getCssAssets('assets/app.ts'),
		);
		self::assertSame(".admin {}\n.shared {}\n.base {}", $factory->getCssContents('assets/app.ts'));
	}

	public function testUnknownEntryFails(): void
	{
		$factory = $this->createFactory([]);
		$this->expectException(ViteException::class);
		$factory->getJsAssets('assets/missing.ts');
	}

	public function testMissingStylesFail(): void
	{
		$factory = $this->createFactory(['assets/app.ts' => ['file' => 'assets/admin-abc.js']]);
		$this->expectException(ViteException::class);
		$factory->getCssContents('assets/app.ts');
	}

	public function testStylesMustStayInTheBuildDirectory(): void
	{
		$factory = $this->createFactory(['assets/app.ts' => ['css' => ['assets/../../other.css']]]);
		$this->expectException(ViteException::class);
		$factory->getCssContents('assets/app.ts');
	}

	/**
	 * @param array<string, mixed> $manifest
	 */
	private function createFactory(array $manifest, UrlScript $url = new UrlScript()): ViteAssetsFactory
	{
		FileSystem::write($this->buildDir . '/.vite/manifest.json', Json::encode($manifest));

		return new ViteAssetsFactory(new PublicDirPathGetter($this->wwwDir, new Request($url)));
	}

}

<?php

declare(strict_types = 1);

namespace App\Api;

use App\Api\Controller\FinanceController;
use App\Api\Controller\FinancialIndependenceController;
use App\Api\Controller\MeController;
use App\Api\Controller\PingController;
use App\Api\Controller\PortfolioInsightsController;
use App\Api\Controller\PortfolioPlanningController;
use App\Api\Controller\PortfolioWriteController;
use App\Asset\Api\AssetPortfolioController;
use App\Currency\Api\ExchangeRateController;
use App\Dashboard\Api\DashboardHistoryController;
use App\Dashboard\Api\DashboardSummaryController;
use App\Dashboard\Api\DashboardValueController;
use App\Goal\Api\PortfolioGoalController;
use App\Home\Device\Record\Api\HomeDeviceRecordController;
use App\Mcp\Http\McpController;
use App\Notification\Api\NotificationController;
use App\OAuth2\Http\AuthorizationController;
use App\OAuth2\Http\OAuthDiscoveryController;
use App\OAuth2\Http\OAuthDynamicRegistrationController;
use App\OAuth2\Http\RevocationController;
use App\OAuth2\Http\TokenController;
use App\OAuth2\OAuthScope;
use App\Statistic\Api\PortfolioStatisticsController;
use App\Stock\AiAnalysis\Api\AiAnalysisController;
use App\Stock\AiAnalysis\InvestmentPlan\Api\InvestmentPlanController;
use App\Stock\Asset\Api\StockAssetController;
use App\Stock\Asset\Api\StockResearchController;
use App\Stock\Dividend\Api\DividendCalendarController;
use App\Stock\Dividend\Api\StockDividendController;
use App\Stock\Position\Api\ClosedPortfolioController;
use App\Stock\Position\Api\StockPortfolioController;
use App\System\Api\SystemOverviewController;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

class RouterFactory
{

	public function __construct(
		private RequestValidationMiddleware $requestValidationMiddleware,
		private ApiAuthenticationMiddlewareFactory $authentication,
	)
	{
	}

	/**
	 * @param App<ContainerInterface|null> $slimApp
	 */
	public function registerRoutes(App $slimApp): void
	{
		$v1Group = $slimApp->group('/api/v1', function (RouteCollectorProxy $v1): void {
			$v1->get('/ping', PingController::class . ':ping');
			$v1->get('/stocks', StockAssetController::class . ':list');
		});

		$v1Group->add($this->requestValidationMiddleware);
		$v1Group->add($this->authentication->create(OAuthScope::API_READ));

		$userGroup = $slimApp->group('/api/v1', function (RouteCollectorProxy $v1): void {
			$v1->get('/dashboard/values', DashboardValueController::class . ':list');
			$v1->get('/stocks/{id}', StockAssetController::class . ':detail');
		});

		$userGroup->add($this->requestValidationMiddleware);
		$userGroup->add($this->authentication->create(OAuthScope::API_READ, requireUser: true));

		$slimApp->get('/api/v1/me', MeController::class . ':me')
			->add($this->requestValidationMiddleware)
			->add($this->authentication->create(
				OAuthScope::PORTFOLIO_READ,
				requireUser: true,
				alternativeScopes: [OAuthScope::API_READ],
			));

		$portfolioGroup = $slimApp->group('/api/v1', function (RouteCollectorProxy $v1): void {
			$v1->get('/system/overview', SystemOverviewController::class . ':overview');
			$v1->get('/notifications', NotificationController::class . ':list');
			$v1->get('/notifications/history', NotificationController::class . ':history');
			$v1->get('/dashboard/summary', DashboardSummaryController::class . ':summary');
			$v1->get('/dashboard/history', DashboardHistoryController::class . ':history');
			$v1->get('/portfolio/statistics', PortfolioStatisticsController::class . ':statistics');
			$v1->get('/portfolio/period-reports', PortfolioStatisticsController::class . ':reports');
			$v1->get('/portfolio/period-reports/{id}', PortfolioStatisticsController::class . ':detail');
			$v1->get('/portfolio/ai-analyses', AiAnalysisController::class . ':list');
			$v1->get('/portfolio/ai-analyses/{id}', AiAnalysisController::class . ':detail');
			$v1->get('/portfolio/investment-plans', InvestmentPlanController::class . ':list');
			$v1->get('/portfolio/investment-plans/{id}', InvestmentPlanController::class . ':detail');
			$v1->get('/portfolio/crypto', AssetPortfolioController::class . ':crypto');
			$v1->get('/portfolio/crypto/closed', AssetPortfolioController::class . ':closedCrypto');
			$v1->get('/portfolio/portu', AssetPortfolioController::class . ':portu');
			$v1->get('/portfolio/dividends', StockDividendController::class . ':portfolio');
			$v1->get('/portfolio/dividends/calendar', DividendCalendarController::class . ':calendar');
			$v1->get('/portfolio/dividends/announcements', PortfolioInsightsController::class . ':announcements');
			$v1->get('/portfolio/dividends/forecasts', PortfolioInsightsController::class . ':forecasts');
			$v1->get('/portfolio/dividends/forecasts/{id}', PortfolioInsightsController::class . ':forecast');
			$v1->get('/portfolio/valuations/fundamentals', PortfolioInsightsController::class . ':fundamentals');
			$v1->get('/portfolio/stocks/order-options', PortfolioWriteController::class . ':options');
			$v1->get('/portfolio/goals', PortfolioGoalController::class . ':list');
			$v1->get('/portfolio/goals/overview', PortfolioGoalController::class . ':overview');
			$v1->get('/portfolio/stocks', StockPortfolioController::class . ':list');
			$v1->get('/portfolio/stocks/closed', ClosedPortfolioController::class . ':list');
			$v1->get('/portfolio/stocks/{id}/research', StockResearchController::class . ':detail');
			$v1->get('/portfolio/valuations', StockResearchController::class . ':valuations');
			$v1->get('/portfolio/watchlist', StockResearchController::class . ':watchlist');
		});
		$portfolioGroup->add($this->requestValidationMiddleware);
		$portfolioGroup->add($this->authentication->create(OAuthScope::PORTFOLIO_READ, requireUser: true));

		$writes = $slimApp->group('/api/v1/portfolio', function (RouteCollectorProxy $portfolio): void {
			$portfolio->post('/portu/values', PortfolioWriteController::class . ':portu');
			$portfolio->post('/stocks/purchases', PortfolioWriteController::class . ':purchase');
			$portfolio->post('/stocks/sales', PortfolioWriteController::class . ':sale');
			$planning = PortfolioPlanningController::class . ':';
			$portfolio->post('/goals', $planning . 'goal');
			$portfolio->put('/goals/{id}', $planning . 'goal');
			$portfolio->post('/watchlist', $planning . 'watchlist');
			$portfolio->put('/watchlist/{id}', $planning . 'watchlist');
			$portfolio->delete('/watchlist/{id}', $planning . 'remove');
			$portfolio->post('/dividends/forecasts', $planning . 'scenario');
			$portfolio->put('/dividends/forecasts/{id}', $planning . 'scenario');
			$portfolio->post('/dividends/forecasts/{id}/default', $planning . 'setDefault');
			$portfolio->post('/dividends/forecasts/{id}/recalculate', $planning . 'recalculate');
			$portfolio->post('/dividends/recalculate', $planning . 'recalculateAll');
			$portfolio->put('/dividends/forecasts/{id}/estimates/{recordId}', $planning . 'estimate');
		});
		$writes->add($this->requestValidationMiddleware);
		$writes->add($this->authentication->create(OAuthScope::PORTFOLIO_WRITE, requireUser: true));

		$independence = $slimApp->map(
			['GET', 'POST'],
			'/api/v1/finance/independence',
			FinancialIndependenceController::class . ':handle',
		);
		$independence->add($this->requestValidationMiddleware);
		$independence->add($this->authentication->create(
			OAuthScope::FINANCE_READ,
			requireUser: true,
			additionalRequiredScope: OAuthScope::PORTFOLIO_READ,
		));

		$financeGroup = $slimApp->group('/api/v1/finance', function (RouteCollectorProxy $finance): void {
			$finance->get('/expenses', FinanceController::class . ':expenses');
			$finance->get('/work-income', FinanceController::class . ':income');
			$finance->get('/work-reports', FinanceController::class . ':reports');
			$finance->get('/work-reports/{id}', FinanceController::class . ':detail');
			$finance->get('/taxes', FinanceController::class . ':taxes');
		});
		$financeGroup->add($this->requestValidationMiddleware);
		$financeGroup->add($this->authentication->create(OAuthScope::FINANCE_READ, requireUser: true));

		$marketGroup = $slimApp->group('/api/v1', function (RouteCollectorProxy $v1): void {
			$v1->get('/exchange-rates', ExchangeRateController::class . ':list');
			$v1->get('/stock-dividends', StockDividendController::class . ':list');
		});
		$marketGroup->add($this->requestValidationMiddleware);
		$marketGroup->add($this->authentication->create(OAuthScope::MARKET_READ));

		$slimApp->post('/api/v1/home/device/record', HomeDeviceRecordController::class . ':create')
			->add($this->requestValidationMiddleware)
			->add($this->authentication->create(OAuthScope::HOME_WRITE, allowLegacy: true, requireUser: true));
		$slimApp->get('/api/v1/home/device/records', HomeDeviceRecordController::class . ':list')
			->add($this->requestValidationMiddleware)
			->add($this->authentication->create(OAuthScope::HOME_READ, allowLegacy: true, requireUser: true));

		$slimApp->post('/api/oauth/token', TokenController::class . ':token');
		$slimApp->post('/api/oauth/revoke', RevocationController::class . ':revoke');
		$slimApp->map(['GET', 'POST'], '/api/oauth/authorize', AuthorizationController::class . ':authorize');
		$slimApp->post('/api/oauth/register', OAuthDynamicRegistrationController::class . ':register');

		$slimApp->get('/.well-known/oauth-protected-resource', OAuthDiscoveryController::class . ':protectedResource');
		$slimApp->get(
			'/.well-known/oauth-protected-resource/api/mcp',
			OAuthDiscoveryController::class . ':protectedResource',
		);
		$slimApp->get(
			'/.well-known/oauth-authorization-server',
			OAuthDiscoveryController::class . ':authorizationServer',
		);

		$slimApp->map(['GET', 'POST', 'DELETE'], '/api/mcp', McpController::class . ':handle')
			->add($this->authentication->create(
				OAuthScope::MCP_READ,
				requireUser: true,
				resourceMetadataPath: '/.well-known/oauth-protected-resource/api/mcp',
			));
	}

}

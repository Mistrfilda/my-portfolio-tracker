<?php

declare(strict_types = 1);

namespace App\OAuth2;

enum OAuthScope: string
{

	case API_READ = 'api:read';
	case PORTFOLIO_READ = 'portfolio:read';
	case PORTFOLIO_WRITE = 'portfolio:write';
	case FINANCE_READ = 'finance:read';
	case MARKET_READ = 'market:read';
	case HOME_READ = 'home:read';
	case HOME_WRITE = 'home:write';
	case MCP_READ = 'mcp:read';

	public function getLabel(): string
	{
		return match ($this) {
			self::API_READ => 'Čtení vlastního portfolia a společných akciových dat',
			self::PORTFOLIO_READ => 'Čtení vlastního portfolia, dividend, watchlistu, valuací, AI analýz a identity uživatele',
			self::PORTFOLIO_WRITE => 'Zápis hodnot Portu, nákupů a uzavření akciových pozic, správa vlastních cílů, '
				. 'watchlistu a predikcí dividend',
			self::FINANCE_READ => 'Čtení vlastních výdajů, příjmů, pracovních přehledů včetně poznámek, daní, odvodů '
				. 'a scénářů finanční nezávislosti',
			self::MARKET_READ => 'Čtení měnových kurzů a dividend společností',
			self::HOME_READ => 'Čtení vlastních domácích zařízení a měření',
			self::HOME_WRITE => 'Zápis měření vlastních domácích zařízení',
			self::MCP_READ => 'Čtení portfolia, výkonnosti, cílů, valuací, dividend, AI analýz, investičních plánů, '
				. 'výdajů, bankovních transakcí, příjmů z práce a daňových přehledů včetně plateb a darů přes MCP',
		};
	}

}

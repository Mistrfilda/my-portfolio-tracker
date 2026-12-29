# MCP server pro osobní finance, portfolio a daně (LAN, pouze čtení)

Aplikace poskytuje bezstavový read-only **Model Context Protocol (MCP)** server na endpointu `/api/mcp` postavený nad oficiálním `mcp/sdk` a stávajícím OAuth 2.1 serverem (`src/OAuth2/`).

Lokální AI agenti v místní síti (Claude Code, Codex CLI, Gemini CLI, Cursor) mohou analyzovat výdaje, příjmy, cíle, výkonnost investic, akcie, kryptoměny a Portu. Mají přístup i k watchlistům, valuacím, dividendám, cenové historii, uloženým AI analýzám, investičním plánům a daňovým přehledům. Mohou také simulovat nákup akcií nebo změnu ročního příjmu bez zápisu do databáze.

---

## Bezpečnost a LAN-only provoz

- **Pouze lokální síť (LAN)**: Server je určen pro provoz na lokální produkční instanci bez zveřejnění do internetu. Cloudové konektory volající MCP z externích serverů (např. webový ChatGPT Connector) se do izolované LAN záměrně nedostanou.
- **Autentizace OAuth 2.1 + PKCE**: Každý požadavek na `/api/mcp` vyžaduje platný uživatelský Bearer access token se scopem `mcp:read` (`requireUser: true`). Client-credentials tokeny bez uživatele jsou odmítnuty (`403`).
- **Izolace per `AppAdmin`**: Veškeré pozice, jednoduchý watchlist, `investorInstructions`, AI analýzy, dividendové záznamy a investiční plány jsou striktně filtrovány podle přihlášeného uživatele z tokenu.
- **Daňové údaje** jsou dostupné i dříve autorizovaným klientům s uživatelským oprávněním `mcp:read`. Zahrnují pracovní příjmy, popisy daňových plateb, příjemce darů a poznámky z přehledu daného uživatele.
- **Osobní finance a cíle** jsou rovněž součástí `mcp:read` pro nové i dříve autorizované klienty. Nástroje pro výdaje a bankovní příjmy vracejí názvy účtů a částky. Vynechávají původní text výpisu a bankovní identifikátory transakcí. Samostatný souhlas `finance:read` se vztahuje na REST API.
- **Striktní read-only režim**: Žádný MCP nástroj nemění databázi, nespouští RabbitMQ joby ani nevolá placená AI API. Surové prompty (`generatedPrompt`) ani `rawResponse` se přes MCP nevrací.
- **OAuth 2.1 Discovery & LAN-safe DCR**:
  - `GET /.well-known/oauth-protected-resource` a `GET /.well-known/oauth-protected-resource/api/mcp` (RFC 9728)
  - `GET /.well-known/oauth-authorization-server` (RFC 8414)
  - `POST /api/oauth/register` (RFC 7591) — přísně omezeno na veřejné PKCE klienty (`token_endpoint_auth_method: "none"`), výhradně scope `mcp:read`, loopback `redirect_uri` (`http://127.0.0.1`, `http://localhost`, `http://[::1]`) a rate limit (10 požadavků/min/IP).

### Konfigurace (`config/config.neon` / `config/config.local.neon`)

```neon
parameters:
	api:
		oauth:
			dynamicClientRegistrationEnabled: true
			publicBaseUrl: null
```

- `dynamicClientRegistrationEnabled`: nastavení na `false` vypne `POST /api/oauth/register` (vrací `403`) a skryje `registration_endpoint` z discovery metadat. V tom případě zaregistruj klienta ručně přes CLI:

```bash
php bin/console oauth:client:create "Claude Code" --public --scope=mcp:read --redirect=http://localhost:54321/callback
```

- `publicBaseUrl`: volitelné přepsání veřejné URL (např. `https://portfolio.home.arpa`), pokud aplikace běží za reverzní proxy bez `X-Forwarded-Proto` / `X-Forwarded-Host`.

---

## Dostupné MCP nástroje (16)

| Nástroj | Popis |
| --- | --- |
| `get_expenses` | Výdaje podle kategorie, účtu a tagu, investice zvlášť, meziroční srovnání po měsících a jednotlivé transakce. |
| `get_income` | Příchozí platby podle měsíce, účtu a typu účtu. Volitelně jednotlivé platby. |
| `get_work_income` | Odpracované hodiny, sazby a výdělky po měsících. U aktuálního měsíce také plán do splnění cíle. |
| `get_portfolio_goals` | Cíle podle roku ukončení, stav, plnění, tempo, riziko nesplnění, úspěšnost a historie konkrétního cíle. |
| `get_assets_overview` | Investováno, aktuální hodnota, zisk a váhy akcií, kryptoměn a Portu včetně společného souhrnu v CZK. |
| `get_portfolio_performance` | Roční a měsíční statistiky v CZK, realizovaný zisk, čisté dividendy, TWR, anualizované TWR, MWR a XIRR. |
| `get_portfolio_overview` | Souhrn akciového portfolia v CZK, otevřené pozice s váhami, rozdělení podle sektorů, měn a brokerských účtů, `investorProfile` a `investorInstructions`. Hodnota každého titulu se mezi účty dělí podle počtu kusů. Nákupy bez účtu patří do `Unassigned`. |
| `get_watchlist` | Sledované `StockAsset` s konsenzem fair value a margin of safety + jednoduchý watchlist s `recommendedEntryPrice`. |
| `search_stocks` | Vyhledání akcie podle tickeru, názvu nebo sektoru/odvětví s příznaky `inPortfolio`, `inWatchlist`, `hasValuation`. |
| `get_stock_valuation_detail` | 36 fundamentů s `importedAt`, 13 valuačních modelů (volitelně bez scénářů), konsenzus, margin of safety, srovnání s odvětvím, rozdíly oproti předchozímu importu a souhrn vlastní pozice. |
| `get_stock_price_history` | Cenová historie (`1M`, `3M`, `6M`, `1Y`, `ALL`) se vzorkováním na `maxPoints`, změnou za období a vzdáleností od 52W high/low. |
| `get_stock_dividends` | Pro `scope="stock"`: yield, payout ratio, safety score, nadcházející a nedávné dividendy. Pro `scope="portfolio"`: roční/měsíční souhrn a forecast v CZK. |
| `get_ai_analyses` | Poslední AI analýzy (`portfolio`, `watchlist`, `market`, `daily_brief`, `single_stock`), akční checklisty a historie per-stock hodnocení bez surových promptů. |
| `get_investment_plans` | Uložené investiční plány s alokacemi, dopadem na portfolio, alternativami, riziky a odkazem na referenční analýzu. |
| `simulate_stock_purchase` | Simulace nákupu celých kusů podle rozpočtu (`amount` a `amountCurrency`) nebo kladného celého počtu kusů (`shares`), volitelně s `priceOverride`. Vrací počet kusů, investovanou částku, průměrnou nákupní cenu, změnu vah pozice i sektoru a odhad roční dividendy. |
| `get_tax_overview` | Daně a odvody OSVČ podle roku. Vrací podklady pro přiznání, výpočty a zálohy pro FÚ, zdravotní pojišťovnu a ČSSZ, doplatky, přeplatky, rezervu, upozornění a volitelný scénář. |

Při zadání rozpočtu simulace zaokrouhlí počet kusů dolů a vrátí nevyužitou částku v měně rozpočtu v poli `simulation.remainingAmount`. Pokud rozpočet nestačí ani na jeden kus, nástroj vrátí chybu. Při přímém zadání počtu kusů je `remainingAmount` rovno `null`.

### Výdaje a příjmy

Všechny tři nástroje přijímají `year` v rozsahu 2020–2100. Bez něj použijí aktuální rok. Bankovní přehledy vybírají platby podle data zaúčtování. Volitelný `month` je číslo od 1 do 12. `generatedAt` označuje čas odpovědi. `lastSettlementDate` udává datum poslední zaúčtované platby ve výběru a samo o sobě nezaručuje úplnost importu.

| Příklad volání | Výsledek |
| --- | --- |
| `get_expenses(year: 2026)` | Podepsané částky v CZK. Odchozí platby jsou záporné. `excludingInvestments` vynechává investice. `monthlyComparison` porovnává stejné měsíce s minulým rokem. Chybějící údaje mají hodnotu `null`. |
| `get_expenses(year: 2026, month: 6, section: "transactions", tagId: 7)` | Detail plateb s doplňkovým tagem ze souhrnu. Lze přidat `category` s přesným názvem kategorie. Jedna platba může mít více tagů, takže součty tagů se překrývají. |
| `get_income(year: 2026, accountType: "business")` | Platby na podnikatelské účty. Hodnota `"personal"` vybere osobní účty, bez filtru se zahrnou oba typy. |
| `get_income(month: 6, section: "transactions")` | Jednotlivé příchozí platby v červnu aktuálního roku. |
| `get_work_income()` | Výdělek za odpracované hodiny. `currentMonthProgress` uvádí zbývající částku, hodiny celkem i na pracovní den včetně dneška. Bez záznamu nebo cíle pro aktuální měsíc je plán `null`. |

Bankovní nástroje standardně vracejí `section: "summary"`. V režimu `"transactions"` vracejí nejvýše 20 plateb od nejnovější. Pro další stránku předej `nextOffset` jako `offset`, dokud nebude `null`.

Příchozí platby mohou zahrnovat přesuny mezi vlastními účty, úhrady za práci nebo dividendy. Při vyhodnocování příjmů tyto zdroje automaticky nesčítej. Odpracovaný měsíc se může lišit od měsíce úhrady.

### Cíle a investice

| Příklad volání | Výsledek |
| --- | --- |
| `get_portfolio_goals(year: 2026, status: "active")` | Aktivní cíle s koncem v daném roce. Další stavy jsou `"planned"` a `"closed"`. Bez filtru se zobrazí všechny stavy, bez roku aktuální rok. `years` obsahuje dostupné roky. Filtr stavu ovlivňuje jen seznam, souhrny a `atRiskCount` platí pro celý rok. |
| `get_portfolio_goals(goalId: "…")` | Detail podle `goal.id` bez filtru roku a stavu. `history.items` obsahuje skutečné a plánované hodnoty. Seznam cílů i historii lze procházet po 20 přes `offset` a příslušný `nextOffset` nebo `history.nextOffset`. |
| `get_assets_overview()` | Váhy podle aktuální hodnoty všech tří tříd investic. `oldestValueAt` je nejstarší čas stažení ceny v dané třídě, u Portu čas aktualizace pozice. Chybějící cena nebo kurz způsobí chybu nástroje. |
| `get_portfolio_performance()` | Dostupné roční výsledky od nejnovějšího. Roční řádek má `month: null`. |
| `get_portfolio_performance(year: 2026)` | Rok a dostupné měsíce. Přidej `month: 6` pro samotný červen. Období bez záznamů se vynechají. U částečných období vždy zkontroluj `from` a `to`. |

Cíle se čtou v uloženém stavu k `goal.updatedAt`. Tempo `goal.pace` se vztahuje ke dni dotazu. U roční výkonnosti značí `unit: "percent"` procenta a rozdíl do cíle je v procentních bodech. Do úspěšnosti se započítávají jen uzavřené cíle. Volání nespouští aktualizaci cílů ani oznámení.

### Daňový přehled

`get_tax_overview` bez parametrů vrátí souhrn aktuálního roku. Parametr `year` přijímá roky 2020–2100 stejně jako webová stránka `/tax-overview/`.

| Příklad volání | Co agent získá |
| --- | --- |
| `get_tax_overview(year: 2026)` | Výchozí `section: "summary"` obsahuje i měsíční příjmy, odpočty, slevy, souhrny dividend podle států, porovnání režimů zdanění, nastavení roku, aktuální ruční dary a počty řádků v `itemCounts`. |
| `get_tax_overview(year: 2026, section: "all")` | Celý přehled včetně všech jednotlivých prodejů akcií, dividend, plateb a darů. U dlouhých přehledů může klient odpověď zkrátit. |
| `get_tax_overview(year: 2026, section: "payments", offset: 20)` | Další stránka plateb. Sekce `stockSales`, `dividends`, `payments` a `donations` vracejí až 20 řádků. Začni od nuly a předávej `nextOffset` jako další `offset`, dokud není `null`. |
| `get_tax_overview(year: 2026, scenarioIncomeCzk: 1500000)` | U otevřeného roku s hotovým přehledem porovná `scenarioComparison` výsledek pro celoroční příjem ze samostatné činnosti před výdaji včetně už přijatých plateb. V režimu `summary` i `all` zůstává původní odhad uložený beze změny. |

`generatedAt` označuje čas odpovědi MCP. Výpočet ve `snapshot` odpovídá poslednímu dokončenému přehledu k datu `completedReport.asOfDate`. Čas dokončení je v `completedReport.processedAt`. Stav nejnovějšího požadavku najdeš v `latestReport`. Pokud přepočet běží nebo selhal, mohou být aktuální `profile` a `manualDonations` novější než výpočet. Ruční dary jsou ve výpočtu už zahrnuté spolu s bankovními dary podle stavu v době výpočtu.

Při `hasSnapshot: false` ještě chybí dokončený výpočet. Přehled vygeneruj ve webové aplikaci. Nástroj nevytváří profil, nespouští přepočet ani neukládá scénář.

## Dostupné MCP prompty (3)

- `evaluate_buy_candidate(ticker, budgetCzk?)` — kompletní vyhodnocení jedné akcie oproti `investorInstructions`, valuacím, dividendám, AI analýzám a volitelné simulaci nákupu.
- `compare_buy_candidates(tickers, budgetCzk?)` — srovnání 2–5 tickerů oddělených čárkou vedle sebe.
- `portfolio_rebalance_check()` — revize koncentrace pozic/sektorů, watchlistu, posledních AI checklistů a investičních plánů.

---

## Napojení lokálních klientů v LAN

Nahraď `https://portfolio.home.arpa` adresou své běžící instance v lokální síti (při prvním připojení se otevře prohlížeč s přihlášením přes `/api/oauth/authorize` a klient si automaticky obnovuje tokeny po dobu 30 dní).

### Claude Code

```bash
claude mcp add --transport http portfolio-tracker https://portfolio.home.arpa/api/mcp
```

### Codex CLI

Přidej do `~/.codex/config.toml`:

```toml
[mcp_servers.portfolio_tracker]
url = "https://portfolio.home.arpa/api/mcp"
```

Poté spusť `codex mcp login portfolio_tracker`.

### Gemini CLI

Přidej do `~/.gemini/settings.json`:

```json
{
  "mcpServers": {
    "portfolio-tracker": {
      "httpUrl": "https://portfolio.home.arpa/api/mcp"
    }
  }
}
```

### Cursor

Přidej do `.cursor/mcp.json` (nebo uživatelské konfigurace Cursoru):

```json
{
  "mcpServers": {
    "portfolio-tracker": {
      "url": "https://portfolio.home.arpa/api/mcp"
    }
  }
}
```

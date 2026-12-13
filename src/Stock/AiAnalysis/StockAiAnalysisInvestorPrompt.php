<?php

declare(strict_types = 1);

namespace App\Stock\AiAnalysis;

class StockAiAnalysisInvestorPrompt
{

	/** @param array<string, mixed> $snapshot */
	public static function fromSnapshot(array $snapshot): string
	{
		$instructions = is_string($snapshot['investorInstructions'] ?? null)
			? $snapshot['investorInstructions']
			: '';
		$investorProfile = is_array($snapshot['investorProfile'] ?? null)
			? $snapshot['investorProfile']
			: null;

		return self::generate($instructions, $investorProfile);
	}

	/**
	 * @param array<string, mixed> $snapshot
	 * @return array<string, mixed>
	 */
	public static function withoutInstructions(array $snapshot): array
	{
		unset($snapshot['investorInstructions']);

		return $snapshot;
	}

	/**
	 * @param array<string, mixed> $snapshot
	 * @return array<string, mixed>
	 */
	public static function withoutInvestorContext(array $snapshot): array
	{
		unset($snapshot['investorInstructions'], $snapshot['investorProfile']);

		return $snapshot;
	}

	/**
	 * @param array<mixed>|null $investorProfile
	 */
	public static function generate(string $instructions, array|null $investorProfile = null): string
	{
		$sections = [];

		if ($investorProfile !== null && $investorProfile !== []) {
			$profileSection = self::generateProfileSection($investorProfile);
			if ($profileSection !== '') {
				$sections[] = $profileSection;
			}
		}

		if (trim($instructions) !== '') {
			$sections[] = implode("\n", [
				'Investor instructions:',
				'Apply these investor preferences and action constraints wherever relevant in company assessments, recommendations, '
					. 'and run-level summaries, respecting their stated scope and exceptions. '
					. 'They take precedence over generic investment preferences, but never change verified facts, independent '
					. 'valuation, immutable identifiers, or the required output schema. Do not conceal risks or force positive conclusions.',
				'Distinguish preferences and current intentions from explicit prohibitions. Do not turn a preference to hold or '
					. 'a current plan not to sell into an unconditional ban. Preserve any conditions under which the investor '
					. 'allows reconsideration, and explain when the evidence meets those conditions.',
				'When the investor identifies holdings as a long-term core or states an intention to retain them, treat the '
					. 'associated allocation as intentional within that scope. Mention the accepted concentration once as neutral '
					. 'context; do not repeatedly present its size alone as a new problem or a reason to sell or trim the core.',
				'Keep material risks visible, but distinguish the accepted allocation from concrete deterioration in fundamentals, '
					. 'dividend safety, or the investment thesis. Escalate those developments with evidence and the relevant '
					. 'reconsideration condition, without implying a change when no comparable earlier evidence is available. '
					. 'Where appropriate, improve diversification through new capital outside the core within the investor constraints.',
				'When the investor explicitly prohibits an action, choose an allowed alternative within the stated scope and '
					. 'exceptions, including in summaries and action checklists. Explain the constraint separately from your '
					. 'financial assessment; a constrained action does not make holding economically attractive.',
				trim($instructions),
			]);
		}

		return implode("\n\n", $sections);
	}

	/**
	 * @param array<mixed> $profile
	 */
	private static function generateProfileSection(array $profile): string
	{
		$lines = [
			'Investor profile:',
			'Use this structured investor profile as authoritative context for portfolio fit, tax-aware return comparisons, '
				. 'execution feasibility, and concentration assessment. Never change verified facts, independent fair value '
				. 'estimates, immutable identifiers, or the required output schema because of this profile.',
		];

		$taxResidence = is_string($profile['taxResidence'] ?? null) ? trim($profile['taxResidence']) : '';
		if ($taxResidence !== '') {
			$lines[] = sprintf(
				'- Tax residence: %s. Account for dividend withholding tax and local tax residency context when '
					. 'comparing net income and trade-offs, without presenting the output as formal tax advice.',
				$taxResidence,
			);
		}

		$baseCurrency = is_string($profile['baseCurrency'] ?? null) ? trim($profile['baseCurrency']) : '';
		if ($baseCurrency !== '') {
			$lines[] = sprintf(
				'- Base currency: %s. Evaluate FX exposure and portfolio weights relative to this currency.',
				$baseCurrency,
			);
		}

		$strategy = is_string($profile['strategy'] ?? null) ? trim($profile['strategy']) : '';
		$horizon = is_string($profile['horizon'] ?? null) ? trim($profile['horizon']) : '';
		$riskTolerance = is_string($profile['riskTolerance'] ?? null) ? trim($profile['riskTolerance']) : '';
		$profileParts = [];
		if ($strategy !== '') {
			$profileParts[] = sprintf('strategy=%s', $strategy);
		}

		if ($horizon !== '') {
			$profileParts[] = sprintf('horizon=%s', $horizon);
		}

		if ($riskTolerance !== '') {
			$profileParts[] = sprintf('riskTolerance=%s', $riskTolerance);
		}

		if ($profileParts !== []) {
			$lines[] = sprintf('- Core profile: %s.', implode(', ', $profileParts));
		}

		if ($strategy === StockAiInvestorStrategyEnum::DIVIDEND_AND_TOTAL_RETURN->value) {
			$lines[] = '- For dividend-paying stocks, assess current income and sustainable dividend growth '
				. 'in the context of long-term total return.';
		}

		$monthlyAmount = $profile['monthlyContributionAmount'] ?? null;
		$monthlyCurrency = is_string($profile['monthlyContributionCurrency'] ?? null)
			? trim($profile['monthlyContributionCurrency'])
			: $baseCurrency;
		if ((is_int($monthlyAmount) || is_float($monthlyAmount)) && $monthlyAmount > 0) {
			$lines[] = sprintf(
				'- Approximate regular new capital inflow: %s %s/month. Consider whether new inflows can gradually '
					. 'dilute moderate concentration instead of forcing unnecessary sales.',
				number_format((float) $monthlyAmount, 0, '.', ' '),
				$monthlyCurrency !== '' ? $monthlyCurrency : 'CZK',
			);
		}

		$maxSingle = $profile['maxSinglePositionPercent'] ?? null;
		$maxSector = $profile['maxSectorPercent'] ?? null;
		$limitParts = [];
		if ((is_int($maxSingle) || is_float($maxSingle)) && $maxSingle > 0) {
			$limitParts[] = sprintf('max single position %.1f%%', (float) $maxSingle);
		}

		if ((is_int($maxSector) || is_float($maxSector)) && $maxSector > 0) {
			$limitParts[] = sprintf('max sector %.1f%%', (float) $maxSector);
		}

		if ($limitParts !== []) {
			$lines[] = sprintf(
				'- Concentration guidelines: %s. Evaluate concentration risks against these explicit thresholds.',
				implode(', ', $limitParts),
			);
		} elseif (
			array_key_exists('maxSinglePositionPercent', $profile)
			|| array_key_exists('maxSectorPercent', $profile)
		) {
			$lines[] = '- Concentration guidelines: no explicit numeric single-position or sector caps supplied; '
				. 'do not invent mandatory percentage ceilings.';
		}

		$lines[] = '- Recommend whole shares only. Round executable share counts down to fit the budget '
			. 'and report any unspent cash separately.';

		if (($profile['considerCapitalGainsTaxTest'] ?? null) === true) {
			$weight = is_int($profile['capitalGainsTaxTestWeightPercent'] ?? null)
				? $profile['capitalGainsTaxTestWeightPercent']
				: StockAiAnalysisSettingsFacade::CAPITAL_GAINS_TAX_TEST_WEIGHT_PERCENT;
			$lines[] = sprintf(
				'- Capital gains time-test rule: when considering selling or trimming an existing position, take '
					. 'holding-period tax test implications (such as the Czech 3-year time test based on purchase dates '
					. 'when supplied) into account only as a secondary factor (~%d%% decision weight). Never treat the '
					. 'tax time test as the sole or primary reason to hold when fundamentals, dividend safety, valuation, '
					. 'or portfolio risk clearly justify reducing.',
				$weight,
			);
		}

		$brokers = is_array($profile['brokers'] ?? null) ? $profile['brokers'] : [];
		$brokerDescriptions = [];
		foreach ($brokers as $broker) {
			if (!is_array($broker)) {
				continue;
			}

			$name = is_string($broker['name'] ?? null) ? trim($broker['name']) : '';
			$provider = is_string($broker['providerLabel'] ?? null)
				? trim($broker['providerLabel'])
				: (is_string($broker['provider'] ?? null) ? trim($broker['provider']) : '');
			$accountType = is_string($broker['accountType'] ?? null) ? trim($broker['accountType']) : '';
			$defaultCurrency = is_string($broker['defaultCurrency'] ?? null) ? trim($broker['defaultCurrency']) : '';
			$notes = is_string($broker['notes'] ?? null) ? trim($broker['notes']) : '';
			$label = $name !== '' ? $name : $provider;
			if ($label === '') {
				continue;
			}

			$meta = [];
			if ($provider !== '' && strcasecmp($provider, $label) !== 0) {
				$meta[] = $provider;
			}

			if ($accountType !== '' && $accountType !== 'standard') {
				$meta[] = 'account=' . $accountType;
			}

			if ($defaultCurrency !== '') {
				$meta[] = 'currency=' . $defaultCurrency;
			}

			$entry = $meta !== [] ? sprintf('%s (%s)', $label, implode(', ', $meta)) : $label;
			if ($notes !== '') {
				$entry .= ': ' . $notes;
			}

			$brokerDescriptions[] = $entry;
		}

		if ($brokerDescriptions !== []) {
			$lines[] = sprintf(
				'- Available broker accounts: %s. Account for broker availability, fee practicality, and where '
					. 'existing positions are held when suggesting buys, additions, or trims.',
				implode('; ', $brokerDescriptions),
			);
		}

		$taxNotes = is_string($profile['taxAndBrokerNotes'] ?? null) ? trim($profile['taxAndBrokerNotes']) : '';
		if ($taxNotes !== '') {
			$lines[] = sprintf('- Tax & broker notes: %s', $taxNotes);
		}

		return count($lines) > 2 ? implode("\n", $lines) : '';
	}

}

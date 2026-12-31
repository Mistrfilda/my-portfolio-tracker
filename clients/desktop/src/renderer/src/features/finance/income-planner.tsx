import { useRef, useState } from 'react';
import { Check, Calculator, Target } from 'lucide-react';
import type { WorkIncomePlan } from '../../../../shared/finance';
import { cn } from '@/lib/utils';
import { Button } from '@/components/ui/button';
import { Panel, Segments } from '../dashboard/section';
import { dateTime, money, percent } from '../dashboard/format';
import { hours, monthNames } from './format';
import { duration, incomeTargets, remainingMinutes } from './income-math';

const weekday = new Intl.DateTimeFormat('cs-CZ', {
	weekday: 'short',
	day: 'numeric',
	timeZone: 'UTC',
});
const field =
	'h-9 w-full rounded-lg border bg-card px-3 text-sm text-foreground';

export function IncomePlanner({
	plan,
	legacyDays,
}: {
	plan: WorkIncomePlan;
	legacyDays: number | null;
}) {
	const calculatorPanel = useRef<HTMLDivElement>(null);
	const fullPlan = useRef<HTMLDivElement>(null);
	const [excluded, setExcluded] = useState<string[]>([]);
	const [custom, setCustom] = useState('');
	const [fallback, setFallback] = useState('');
	const [expanded, expand] = useState(false);
	const [estimate, setEstimate] = useState<{
		daily: boolean;
		minutes: number;
	} | null>(null);
	const { amount, workingDays, today } = plan;
	const rate = (plan.hourlyRate ?? 0) > 0 ? plan.hourlyRate! : Number(fallback);
	const days =
		legacyDays ?? workingDays.filter((day) => !excluded.includes(day)).length;
	const goal = plan.goal && plan.goal > 0 ? plan.goal : null;
	const { all, visible, next, target } = incomeTargets(
		amount,
		goal,
		plan.milestones,
	);
	const selected =
		custom === '' ? target : Number(custom) > 0 ? Number(custom) : undefined;
	const left = (n: number, divisor = 1) =>
		remainingMinutes(amount, n, rate, divisor);
	const progress = goal ? (amount / goal) * 100 : 0;
	const projected = estimate
		? estimate.daily
			? plan.hours + (estimate.minutes * days) / 60
			: estimate.minutes / 60
		: plan.hours;
	function choose(n: number) {
		setCustom(String(n));
		requestAnimationFrame(() =>
			calculatorPanel.current?.scrollIntoView({ block: 'nearest' }),
		);
		setEstimate({
			daily: days > 0,
			minutes: days
				? (left(n, days) ?? 0)
				: (remainingMinutes(0, n, rate) ?? 0),
		});
	}
	return (
		<div className="space-y-4 tabular-nums">
			<div className="grid gap-4 min-[1190px]:grid-cols-[1.25fr_1fr]">
				<Panel
					title={
						monthNames[Number(today.slice(5, 7)) - 1] + ' ' + today.slice(0, 4)
					}
					caption={
						plan.updatedAt
							? 'Aktualizováno ' + dateTime(plan.updatedAt)
							: 'Zatím bez záznamu'
					}
					actions={
						<Button
							variant="outline"
							size="sm"
							onClick={() =>
								estimate ? setEstimate(null) : choose(selected ?? amount)
							}
							aria-expanded={!!estimate}
						>
							<Calculator /> Kalkulačka
						</Button>
					}
				>
					<div className="space-y-4 text-sm">
						<div>
							<strong className="text-3xl tracking-tight">
								{money(amount, 'CZK', 2)}
							</strong>
							<p className="mt-1 text-muted-foreground">
								Odpracováno {hours(plan.hours)} ·{' '}
								{rate > 0 ? money(rate) + '/h' : 'Sazba není k dispozici'}
							</p>
						</div>
						{!(plan.hourlyRate && plan.hourlyRate > 0) && (
							<label className="block text-xs">
								Sazba pro odhad v Kč/h
								<input
									type="number"
									min="1"
									value={fallback}
									className={field}
									onChange={(e) => setFallback(e.target.value)}
								/>
							</label>
						)}
						{goal ? (
							<div>
								<div className="flex items-center gap-2 font-medium">
									<Target className="size-4 text-primary" /> Měsíční cíl{' '}
									{money(goal)}{' '}
									<strong className="ml-auto">
										{percent(progress, false, 1)}
									</strong>
								</div>
								<div
									role="progressbar"
									aria-label="Plnění měsíčního cíle"
									aria-valuenow={Math.max(0, Math.min(100, progress))}
									className="mt-2 h-2 overflow-hidden rounded-full bg-muted"
								>
									<div
										className={cn(
											'h-full rounded-full',
											progress >= 100 ? 'bg-positive' : 'bg-chart-1',
										)}
										style={{
											width: Math.min(100, Math.max(0, progress)) + '%',
										}}
									/>
								</div>
								{progress >= 100 && (
									<div className="mt-1 text-xs text-positive">
										Splněno · {money(amount - goal)} nad cílem
									</div>
								)}
							</div>
						) : (
							<p className="text-muted-foreground">
								Aktivní měsíční cíl není nastavený.
							</p>
						)}
						<div className="grid gap-3 rounded-xl bg-accent p-4 text-accent-foreground sm:grid-cols-2">
							<div aria-live="polite">
								{selected ? (
									selected <= amount ? (
										<strong>Cíl je splněn.</strong>
									) : (
										<>
											<div className="text-xs">
												{selected === goal
													? 'Do cíle'
													: selected === next
														? 'K milníku'
														: 'Do částky'}{' '}
												{money(selected)} zbývá {money(selected - amount)}
											</div>
											{rate > 0 ? (
												<>
													<strong className="my-1 block text-xl">
														{duration(left(selected, days || 1))}{' '}
														{days ? 'denně' : 'celkem'}
													</strong>
													<span className="text-xs">
														{days
															? hours((selected - amount) / rate) +
																' celkem · pracovních dnů ' +
																days
															: 'Nezbývá žádný pracovní den.'}
													</span>
												</>
											) : (
												<span>Pro výpočet hodin zadejte kladnou sazbu.</span>
											)}
										</>
									)
								) : (
									<span>
										{custom
											? 'Zadejte kladnou částku.'
											: all.length
												? 'Všechny milníky splněny'
												: 'Zadejte cílovou částku.'}
									</span>
								)}
							</div>
							<label className="self-center text-xs">
								Zkusit cílový příjem v Kč
								<input
									className={cn(field, 'mt-1')}
									type="number"
									min="1"
									value={custom}
									placeholder={target ? String(target) : 'Částka'}
									onChange={(e) => {
										setCustom(e.target.value);
										setEstimate(null);
									}}
								/>
							</label>
						</div>
						{!!workingDays.length && (
							<div>
								<p className="mb-2 text-xs text-muted-foreground">
									Pracovní dny včetně dneška · kliknutím vynecháte den
								</p>
								<div className="flex flex-wrap gap-1">
									{workingDays.map((day) => {
										const active = !excluded.includes(day);
										return (
											<Button
												key={day}
												size="xs"
												variant={active ? 'secondary' : 'ghost'}
												className={
													active ? '' : 'text-muted-foreground line-through'
												}
												aria-pressed={active}
												disabled={active && days === 1}
												onClick={() =>
													setExcluded(
														active
															? [...excluded, day]
															: excluded.filter((d) => d !== day),
													)
												}
											>
												{weekday.format(new Date(day))}
											</Button>
										);
									})}
								</div>
							</div>
						)}
					</div>
				</Panel>
				<Panel
					title="Nejbližší cíle"
					caption={'Pracovní dny · ' + days}
					actions={
						<Button
							variant="ghost"
							size="sm"
							onClick={() => {
								expand(!expanded);
								if (!expanded)
									requestAnimationFrame(() =>
										fullPlan.current?.scrollIntoView({ block: 'nearest' }),
									);
							}}
							aria-expanded={expanded}
						>
							{expanded ? 'Sbalit' : 'Všechny (' + all.length + ')'}
						</Button>
					}
				>
					<div className="grid grid-cols-[1.45fr_1fr_1fr] px-2 text-right text-xs text-muted-foreground">
						<span className="text-left">Milník</span>
						<span>Zbývá</span>
						<span>Na den</span>
					</div>
					{visible.map((n) => (
						<button
							key={n}
							type="button"
							disabled={amount >= n}
							onClick={() => choose(n)}
							className={cn(
								'mt-1 grid w-full grid-cols-[1.45fr_1fr_1fr] items-center rounded-lg px-2 py-3 text-right text-sm hover:bg-muted',
								n === goal && 'bg-accent text-accent-foreground',
								amount >= n && 'text-positive',
							)}
						>
							<span className="flex flex-wrap items-center gap-1.5 text-left font-semibold">
								{amount >= n && <Check className="size-4" />}
								{money(n)}
								{(n === goal || n === next) && (
									<small className="rounded bg-primary/10 px-1 text-primary">
										{n === goal ? 'Cíl' : 'Další'}
									</small>
								)}
							</span>
							<span>{amount >= n ? 'Splněno' : duration(left(n))}</span>
							<strong>{amount >= n ? '—' : duration(left(n, days))}</strong>
						</button>
					))}
					<p className="mt-3 border-t pt-3 text-xs text-muted-foreground">
						Výběrem milníku otevřete kalkulačku. Odhady nemění uložený cíl.
					</p>
				</Panel>
			</div>
			{estimate && (
				<div ref={calculatorPanel}>
					<Panel
						title="Kalkulačka příjmu"
						actions={
							<Segments
								label="Režim kalkulačky"
								options={
									days
										? [
												{ value: 'daily', label: 'Na den' },
												{ value: 'monthly', label: 'Za měsíc' },
											]
										: [{ value: 'monthly', label: 'Za měsíc' }]
								}
								value={estimate.daily ? 'daily' : 'monthly'}
								onChange={(mode) => {
									const daily = mode === 'daily';
									setEstimate({
										daily,
										minutes: Math.round(
											(daily
												? Math.max(0, projected - plan.hours) / days
												: projected) * 60,
										),
									});
								}}
							/>
						}
					>
						<div className="grid grid-cols-[1.6fr_1fr] items-center gap-6">
							<div>
								<div className="flex items-center justify-between">
									<Button
										size="sm"
										variant="outline"
										aria-label="Ubrat čas"
										onClick={() =>
											setEstimate({
												...estimate,
												minutes: Math.max(
													0,
													estimate.minutes - (estimate.daily ? 15 : 60),
												),
											})
										}
									>
										−
									</Button>
									<strong>
										{duration(estimate.minutes)}{' '}
										{estimate.daily ? 'denně' : 'za měsíc'}
									</strong>
									<Button
										size="sm"
										variant="outline"
										aria-label="Přidat čas"
										onClick={() =>
											setEstimate({
												...estimate,
												minutes: estimate.minutes + (estimate.daily ? 15 : 60),
											})
										}
									>
										+
									</Button>
								</div>
								<input
									type="range"
									min={0}
									max={Math.max(estimate.minutes, estimate.daily ? 720 : 12000)}
									aria-label="Plánovaný čas"
									aria-valuetext={duration(estimate.minutes)}
									className="my-3 w-full accent-primary"
									value={estimate.minutes}
									onChange={(e) =>
										setEstimate({
											...estimate,
											minutes: Number(e.target.value),
										})
									}
								/>
								<div className="flex flex-wrap gap-1">
									{plan.hourOptions.map((h) => (
										<Button
											size="xs"
											key={h}
											variant="secondary"
											title={money(h * rate)}
											onClick={() =>
												setEstimate({ daily: false, minutes: h * 60 })
											}
										>
											{hours(h)}
										</Button>
									))}
								</div>
							</div>
							<div
								className="space-y-2 rounded-xl bg-muted/60 p-4 text-sm"
								aria-live="polite"
							>
								<p>Odhad za měsíc · {hours(projected)}</p>
								<strong className="text-2xl">
									{rate > 0 ? money(projected * rate) : 'Chybí sazba'}
								</strong>
								{goal && rate > 0 && (
									<p>
										{money(Math.abs(projected * rate - goal))}{' '}
										{projected * rate >= goal ? 'nad cílem' : 'do cíle'}
									</p>
								)}
								{projected < plan.hours && (
									<p className="text-warning">
										Odhad je nižší než odpracovaný čas.
									</p>
								)}
								{selected && (
									<Button
										size="sm"
										variant="outline"
										onClick={() => choose(selected)}
									>
										Dorovnat {money(selected)}
									</Button>
								)}
							</div>
						</div>
					</Panel>
				</div>
			)}
			{expanded && (
				<div ref={fullPlan}>
					<Panel title="Kompletní plán cílů">
						<table className="w-full text-right text-sm">
							<thead className="text-xs text-muted-foreground">
								<tr>
									<th className="text-left">Částka</th>
									<th>Celkem</th>
									<th>Zbývá</th>
									<th>Ø / kalendářní den</th>
									<th>Ø / pracovní den</th>
								</tr>
							</thead>
							<tbody className="divide-y">
								{all.map((n) => (
									<tr key={n}>
										<td className="py-2 text-left">
											<button
												className="font-semibold text-primary"
												onClick={() => choose(n)}
											>
												{money(n)}
											</button>
										</td>
										<td>{duration(remainingMinutes(0, n, rate))}</td>
										<td>{duration(left(n))}</td>
										<td>
											{legacyDays === null
												? duration(left(n, plan.calendarDays))
												: '—'}
										</td>
										<td>{duration(left(n, days))}</td>
									</tr>
								))}
							</tbody>
						</table>
					</Panel>
				</div>
			)}
		</div>
	);
}

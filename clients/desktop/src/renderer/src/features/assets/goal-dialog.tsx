import { useState } from 'react';
import { useNavigate } from 'react-router';
import {
	goalTypes,
	goalRepetitions,
	type PortfolioGoal,
} from '../../../../shared/dashboard';
import type { IndependenceInput } from '../../../../shared/independence';
import {
	validGoalPeriod,
	type PlanningReceipt,
} from '../../../../shared/portfolio';
import { useSession } from '@/lib/session';
import { labels, repetition } from '../dashboard/goal-period';
import {
	AmountField,
	EntryDialog,
	field,
	input,
} from '../portfolio/entry-dialog';
import { decimal, today } from '../portfolio/inputs';

interface GoalDialogProps {
	goal?: PortfolioGoal;
	projection?: {
		scenario: IndependenceInput;
		target: number;
		date: string | null;
	};
	onClose: () => void;
	refresh: () => void;
}

export function GoalDialog({
	goal,
	projection,
	onClose,
	refresh,
}: GoalDialogProps) {
	const { state } = useSession();
	const navigate = useNavigate();
	const [name, setName] = useState(
		goal?.name ?? (projection ? 'Finanční nezávislost' : ''),
	);
	const [type, setType] = useState<PortfolioGoal['type']>(
		goal?.type ?? 'portfolio_value',
	);
	const [startDate, setStartDate] = useState(goal?.startDate ?? today());
	const [endDate, setEndDate] = useState(
		goal?.endDate ??
			(projection ? (projection.date ?? '') : today().slice(0, 4) + '-12-31'),
	);
	const [amount, setAmount] = useState(
		goal
			? String(goal.targetValue)
			: projection
				? String(Math.round(projection.target * 100) / 100)
				: '',
	);
	const [repeatable, setRepeatable] = useState<PortfolioGoal['repeatable']>(
		goal?.repeatable ?? null,
	);
	const annual = type === 'annual_performance';
	const targetValue = decimal(amount);
	const period = { startDate, endDate, repeatable, type };
	const validPeriod = validGoalPeriod(period);
	function changeType(value: string) {
		const next = goalTypes.find((item) => item === value);
		if (!next) return;
		setType(next);
		setRepeatable(null);
		if (next === 'annual_performance') {
			const year = (startDate || today()).slice(0, 4);
			setStartDate(year + '-01-01');
			setEndDate(year + '-12-31');
		} else if (next === 'monthly_income') {
			const month = (startDate || today()).slice(0, 7);
			const end = new Date(month + '-01T00:00:00Z');
			end.setUTCMonth(end.getUTCMonth() + 1, 0);
			setStartDate(month + '-01');
			setEndDate(end.toISOString().slice(0, 10));
		}
	}
	return (
		<EntryDialog<PlanningReceipt>
			title={goal ? 'Upravit cíl' : 'Nový cíl portfolia'}
			description={
				projection
					? 'S cílem se uloží také vstupní hodnoty scénáře. Částku i termín můžete upravit.'
					: goal
						? 'Typ cíle a případný původní scénář zůstanou zachovány.'
						: 'Cíl najdete v roce jeho ukončení. Plnění se aktualizuje při přepočtu portfolia.'
			}
			submitLabel={goal ? 'Uložit změny' : 'Vytvořit cíl'}
			onClose={onClose}
			refresh={refresh}
			onSaved={({ id }) => {
				onClose();
				void navigate('/goals?year=' + endDate.slice(0, 4) + '&goal=' + id, {
					state: state?.revision,
				});
			}}
			save={
				targetValue !== null && validPeriod
					? () =>
							window.desktop!.portfolio.saveGoal({
								id: goal?.id ?? null,
								name: name.trim() || null,
								...period,
								targetValue,
								...(projection ? { scenario: projection.scenario } : {}),
							})
					: null
			}
		>
			<label className={field}>
				Název cíle
				<input
					className={input}
					value={name}
					onChange={(event) => setName(event.target.value)}
					maxLength={100}
					placeholder="Nepovinné"
				/>
			</label>
			<label className={field}>
				Typ cíle
				<select
					className={input}
					disabled={!!goal || !!projection}
					value={type}
					onChange={(event) => changeType(event.target.value)}
				>
					{goalTypes.map((key) => (
						<option key={key} value={key}>
							{labels[key]}
						</option>
					))}
				</select>
			</label>
			<div className="grid grid-cols-2 gap-3">
				<label className={field}>
					Začátek
					<input
						className={input}
						type="date"
						min="1900-01-01"
						max="9999-12-31"
						required
						value={startDate}
						onChange={(event) => setStartDate(event.target.value)}
					/>
				</label>
				<label className={field}>
					Konec
					<input
						className={input}
						type="date"
						min={startDate || '1900-01-01'}
						max="9999-12-31"
						required
						value={endDate}
						onChange={(event) => setEndDate(event.target.value)}
					/>
				</label>
				<AmountField
					label={annual ? 'Cílový výnos (%)' : 'Cílová hodnota (Kč)'}
					value={amount}
					onChange={setAmount}
				/>
				<label className={field}>
					Opakování
					<select
						className={input}
						value={repeatable ?? ''}
						onChange={(event) =>
							setRepeatable(
								goalRepetitions.find((key) => key === event.target.value) ??
									null,
							)
						}
					>
						<option value="">Žádné</option>
						{goalRepetitions
							.filter((key) =>
								annual
									? key === 'yearly'
									: type !== 'monthly_income' ||
										key === 'monthly' ||
										key === 'weekly',
							)
							.map((key) => (
								<option key={key} value={key}>
									{repetition[key]}
								</option>
							))}
					</select>
				</label>
			</div>
			{!validPeriod && (
				<p className="text-sm text-warning">
					{annual
						? 'Roční výkonnost vyžaduje celý kalendářní rok od 1. ledna do 31. prosince.'
						: !endDate
							? 'Zvolte termín ukončení cíle.'
							: 'Zkontrolujte začátek a konec cíle.'}
				</p>
			)}
		</EntryDialog>
	);
}

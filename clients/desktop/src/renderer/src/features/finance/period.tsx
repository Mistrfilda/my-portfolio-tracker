import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { monthNames } from './format';

export function YearPicker({
	year,
	onChange,
}: {
	year: number;
	onChange: (year: number) => void;
}) {
	const last = new Date().getFullYear() + 1;
	return (
		<div className="flex items-center gap-1">
			<Button
				aria-label="Předchozí rok"
				size="icon-sm"
				variant="ghost"
				disabled={year <= 2020}
				onClick={() => onChange(year - 1)}
			>
				<ChevronLeft aria-hidden="true" />
			</Button>
			<select
				className="h-9 rounded-lg border bg-card px-3 text-sm font-medium"
				aria-label="Rok"
				value={year}
				onChange={(e) => onChange(Number(e.target.value))}
			>
				{Array.from({ length: last - 2019 }, (_, i) => (
					<option key={i}>{last - i}</option>
				))}
			</select>
			<Button
				aria-label="Další rok"
				size="icon-sm"
				variant="ghost"
				disabled={year >= last}
				onClick={() => onChange(year + 1)}
			>
				<ChevronRight aria-hidden="true" />
			</Button>
		</div>
	);
}

export function MonthPicker({
	month,
	onChange,
}: {
	month: number | null;
	onChange: (month: number | null) => void;
}) {
	return (
		<select
			className="h-9 rounded-lg border bg-card px-3 text-sm font-medium"
			aria-label="Měsíc"
			value={month ?? ''}
			onChange={(e) => onChange(e.target.value ? Number(e.target.value) : null)}
		>
			<option value="">Celý rok</option>
			{monthNames.map((name, i) => (
				<option key={name} value={i + 1}>
					{name}
				</option>
			))}
		</select>
	);
}

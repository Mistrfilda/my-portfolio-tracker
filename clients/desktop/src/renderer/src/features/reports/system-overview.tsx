import {
	ChartNoAxesCombined,
	CircleAlert,
	CircleCheck,
	Database,
	Download,
	SlidersHorizontal,
	type LucideIcon,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { ReportLayout } from './report-layout';
import { useResource } from './use-report';

const load = () => window.desktop!.reports.systemOverview();
const date = new Intl.DateTimeFormat('cs-CZ', {
	day: '2-digit',
	month: '2-digit',
	year: 'numeric',
	timeZone: 'Europe/Prague',
});
const time = new Intl.DateTimeFormat('cs-CZ', {
	hour: '2-digit',
	minute: '2-digit',
	second: '2-digit',
	timeZone: 'Europe/Prague',
});

function List({
	title,
	icon: Icon,
	color,
	children,
}: {
	title: string;
	icon: LucideIcon;
	color: string;
	children: ReactNode;
}) {
	return (
		<Card className="min-w-0 gap-0 px-4 pt-0 pb-2 xl:px-5">
			<h2 className="flex items-center gap-3 border-b py-3 font-semibold xl:py-4">
				<span
					className={cn('grid size-8 place-items-center rounded-lg', color)}
				>
					<Icon className="size-5" aria-hidden="true" />
				</span>
				{title}
			</h2>
			<dl className="grid flex-1 divide-y text-[13px] leading-5 tabular-nums lg:text-sm">
				{children}
			</dl>
		</Card>
	);
}

function Row({ label, children }: { label: string; children: ReactNode }) {
	return (
		<div className="flex items-center justify-between gap-2 py-2 lg:gap-3 xl:py-2.5">
			<dt className="text-muted-foreground">{label}</dt>
			<dd className="flex items-center gap-2 text-right whitespace-nowrap">
				{children}
			</dd>
		</div>
	);
}

function Coverage({ count, total }: { count: number | null; total: number }) {
	return (
		<>
			{count !== null && count !== total && (
				<CircleAlert className="size-4.5 text-warning" aria-hidden="true" />
			)}
			{count === total && total > 0 && (
				<CircleCheck className="size-4.5 text-positive" aria-hidden="true" />
			)}
			<span className="text-muted-foreground">
				<strong className="font-semibold text-foreground">
					{count ?? '—'}
				</strong>{' '}
				z {total}
			</span>
		</>
	);
}

function Timestamp({ value }: { value: string | null }) {
	if (value === null) return '—';
	const instant = new Date(value);
	return (
		<time dateTime={value} className="flex gap-2 lg:gap-3">
			<span className="text-muted-foreground">{date.format(instant)}</span>
			<span className="font-medium">{time.format(instant)}</span>
		</time>
	);
}

function quantity(
	count: number | null,
	one: string,
	few: string,
	many: string,
) {
	if (count === null) return '—';
	const unit = count === 1 ? one : count >= 2 && count <= 4 ? few : many;
	return (
		<span className="text-muted-foreground">
			<strong className="font-semibold text-foreground">{count}</strong> {unit}
		</span>
	);
}

function Version({ value }: { value: string }) {
	return (
		<code className="rounded-md bg-muted px-2 py-0.5 text-[13px] font-semibold">
			{value}
		</code>
	);
}

export default function SystemOverview() {
	const report = useResource(load);
	const data = report.view?.data;
	return (
		<ReportLayout title="Systémové informace" {...report}>
			{data && (
				<div className="grid grid-cols-2 gap-4 xl:gap-5">
					<List
						title="Aktuálnost akcií"
						icon={ChartNoAxesCombined}
						color="bg-primary/10 text-primary"
					>
						<Row label="Ceny akcií">
							<Coverage count={data.priceCount} total={data.priceTotal} />
						</Row>
						<Row label="Dividendy">
							<Coverage count={data.dividendCount} total={data.dividendTotal} />
						</Row>
						<Row label="Valuace">
							<Coverage
								count={data.valuationCount}
								total={data.valuationTotal}
							/>
						</Row>
						<Row label="Cíle analytiků">
							<Coverage
								count={data.analystTargetCount}
								total={data.valuationTotal}
							/>
						</Row>
					</List>
					<List
						title="Poslední aktualizace"
						icon={Download}
						color="bg-positive/10 text-positive"
					>
						<Row label="Ceny z Twelve Data">
							<Timestamp value={data.twelveDataUpdatedAt} />
						</Row>
						<Row label="Ceny z PSE">
							<Timestamp value={data.pseUpdatedAt} />
						</Row>
						<Row label="Ceny přes Puppeteer">
							<Timestamp value={data.puppeteerUpdatedAt} />
						</Row>
						<Row label="Dividendy">
							<Timestamp value={data.dividendsUpdatedAt} />
						</Row>
						<Row label="Valuace">
							<Timestamp value={data.valuationsUpdatedAt} />
						</Row>
					</List>
					<List
						title="Další data"
						icon={Database}
						color="bg-chart-2/10 text-chart-2"
					>
						<Row label="Kurzy ČNB">
							{quantity(data.cnbCurrencyCount, 'měna', 'měny', 'měn')}
						</Row>
						<Row label="Kurzy ECB">
							{quantity(data.ecbCurrencyCount, 'měna', 'měny', 'měn')}
						</Row>
						<Row label="Kryptoměny">
							{quantity(data.cryptoPriceCount, 'cena', 'ceny', 'cen')}
						</Row>
						<Row label="Klasifikace akcií">
							{quantity(data.industryCount, 'odvětví', 'odvětví', 'odvětví')}
						</Row>
					</List>
					<List
						title="Systém"
						icon={SlidersHorizontal}
						color="bg-muted text-muted-foreground"
					>
						<Row label="Monitoring akcií od">
							<Timestamp value={data.monitoringEnabledAt} />
						</Row>
						<Row label="Zpracování výdajových tagů">
							<Timestamp value={data.expenseTagsProcessedAt} />
						</Row>
						<Row label="Verze nasazení PHP">
							<Version value={data.phpDeployVersion} />
						</Row>
						<Row label="Verze nasazení NGINX">
							<Version value={data.nginxDeployVersion} />
						</Row>
					</List>
				</div>
			)}
		</ReportLayout>
	);
}

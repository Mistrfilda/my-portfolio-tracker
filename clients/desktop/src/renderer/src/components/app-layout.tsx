import {
	Bell,
	Bitcoin,
	BrainCircuit,
	BriefcaseBusiness,
	Calculator,
	ChartColumn,
	ChartNoAxesColumnIncreasing,
	ClipboardList,
	History,
	Landmark,
	PanelLeftClose,
	PanelLeftOpen,
	ReceiptText,
	Scale,
	Settings2,
	Sparkles,
	Star,
	UserRound,
} from 'lucide-react';
import { useState } from 'react';
import { NavLink, Outlet, useLocation } from 'react-router';
import { Button } from '@/components/ui/button';
import { notificationRoutes } from '@/lib/notification-routes';
import { cn } from '@/lib/utils';
import { useSession } from '@/lib/session';

const navigation = [
	{
		group: 'Portfolio',
		items: [
			notificationRoutes.overview,
			{ to: '/statistics', label: 'Statistiky', icon: ChartColumn },
			notificationRoutes.goals,
			{ to: '/notifications', label: 'Oznámení', icon: Bell },
		],
	},
	{
		group: 'Investice',
		items: [
			notificationRoutes.stocks,
			{ to: '/stocks/closed', label: 'Uzavřené pozice', icon: History },
			notificationRoutes.dividends,
			{ to: '/crypto', label: 'Kryptoměny', icon: Bitcoin },
			notificationRoutes.portu,
		],
	},
	{
		group: 'Analýzy',
		items: [
			{ to: '/watchlist', label: 'Watchlist', icon: Star },
			{ to: '/valuations', label: 'Valuace', icon: Scale },
			{ to: '/ai-analyses', label: 'AI analýzy', icon: BrainCircuit },
			{ to: '/investment-plans', label: 'AI investiční plány', icon: Sparkles },
		],
	},
	{
		group: 'Finance',
		items: [
			{ to: '/finance/expenses', label: 'Přehled výdajů', icon: ReceiptText },
			{
				to: '/finance/work-income',
				label: 'Příjmy z práce',
				icon: BriefcaseBusiness,
			},
			{
				to: '/finance/work-reports',
				label: 'Pracovní přehledy',
				icon: ClipboardList,
			},
			{
				to: '/finance/independence',
				label: 'Finanční nezávislost',
				icon: Calculator,
			},
			{ to: '/finance/taxes', label: 'Daně a odvody', icon: Landmark },
		],
	},
];

const sidebarKey = 'portfolio:sidebar-collapsed';

function readCollapsed() {
	try {
		return localStorage.getItem(sidebarKey) === 'true';
	} catch {
		return false;
	}
}

function Sidebar() {
	const { state } = useSession();
	const [collapsed, setCollapsed] = useState(readCollapsed);
	const toggleLabel = collapsed ? 'Rozbalit navigaci' : 'Sbalit navigaci';
	const ToggleIcon = collapsed ? PanelLeftOpen : PanelLeftClose;
	const name = state?.user?.name || state?.user?.username;
	function toggle() {
		setCollapsed(!collapsed);
		try {
			localStorage.setItem(sidebarKey, String(!collapsed));
		} catch {
			// The sidebar can still be resized for the current session.
		}
	}

	return (
		<aside
			className={cn(
				'flex shrink-0 flex-col border-r bg-sidebar px-3',
				collapsed ? 'w-20' : 'w-52 xl:w-56',
			)}
		>
			<div className="window-drag flex shrink-0 items-center justify-between gap-2 px-1 pt-11 pb-2 [@media(min-height:740px)]:pb-6">
				{!collapsed && (
					<div className="flex items-center gap-2.5 font-semibold tracking-tight">
						<span className="grid size-8 place-items-center rounded-[10px] bg-linear-to-br from-brand-light to-brand text-white shadow-xs">
							<ChartNoAxesColumnIncreasing
								className="size-5"
								aria-hidden="true"
							/>
						</span>
						My Portfolio
					</div>
				)}
				<Button
					aria-label={toggleLabel}
					title={toggleLabel}
					aria-expanded={!collapsed}
					aria-controls="navigation"
					variant="ghost"
					size="icon-sm"
					className={cn('text-muted-foreground', collapsed && 'mx-auto')}
					onClick={toggle}
				>
					<ToggleIcon className="size-[18px]" aria-hidden="true" />
				</Button>
			</div>
			<nav
				id="navigation"
				aria-label="Hlavní navigace"
				className="flex min-h-0 flex-1 flex-col"
			>
				<div className="min-h-0 space-y-1 overflow-y-auto [@media(min-height:760px)]:space-y-2 [@media(min-height:900px)]:space-y-4">
					{navigation.map(({ group, items }) => (
						<div key={group} role="group" aria-label={group}>
							{collapsed ? (
								<div className="mx-3 mb-3 border-t" />
							) : (
								<p className="px-3 text-[11px] leading-4 font-semibold tracking-[0.09em] text-muted-foreground uppercase [@media(min-height:760px)]:mb-1">
									{group}
								</p>
							)}
							<div>
								{items.map(({ to, label, icon: Icon }) => (
									<NavLink
										key={to}
										to={to}
										end
										aria-label={label}
										title={collapsed ? label : undefined}
										className={({ isActive }) =>
											cn(
												'flex h-[clamp(23px,calc(5vh-11px),40px)] items-center gap-2 rounded-lg text-sm font-medium transition-colors focus-visible:-outline-offset-2',
												collapsed ? 'mx-auto w-10 justify-center' : 'px-2.5',
												isActive
													? 'bg-accent font-semibold text-accent-foreground'
													: 'text-muted-foreground hover:bg-muted hover:text-foreground',
											)
										}
									>
										<Icon className="size-[17px] shrink-0" aria-hidden="true" />
										{!collapsed && label}
									</NavLink>
								))}
							</div>
						</div>
					))}
				</div>
				<div className="mt-auto shrink-0 border-t py-1 [@media(min-height:740px)]:py-2.5">
					<NavLink
						to="/settings"
						aria-label="Nastavení"
						title="Nastavení"
						className={({ isActive }) =>
							cn(
								'flex h-12 items-center gap-2.5 rounded-lg px-2.5 transition-colors',
								isActive
									? 'bg-accent text-accent-foreground'
									: 'hover:bg-muted',
								collapsed && 'justify-center',
							)
						}
					>
						{!collapsed && (
							<>
								<span
									className="grid size-8 shrink-0 place-items-center rounded-full bg-accent text-sm font-semibold text-accent-foreground"
									aria-hidden="true"
								>
									{name ? (
										name.trim().slice(0, 1).toUpperCase()
									) : (
										<UserRound className="size-4" />
									)}
								</span>
								<span className="min-w-0 flex-1">
									<span className="block truncate text-[13px] font-semibold">
										{name || 'Nepřihlášeno'}
									</span>
									<span className="block text-xs text-muted-foreground">
										Nastavení
									</span>
								</span>
							</>
						)}
						<Settings2 className="size-[17px] shrink-0" aria-hidden="true" />
					</NavLink>
				</div>
			</nav>
		</aside>
	);
}

export function AppLayout() {
	const location = useLocation();
	return (
		<div className="flex h-screen min-h-0 overflow-hidden">
			<Sidebar />
			<main
				key={location.pathname + location.search}
				className="relative min-w-0 flex-1 scroll-pt-20 overflow-y-auto px-5 lg:px-7"
			>
				<Outlet />
			</main>
		</div>
	);
}

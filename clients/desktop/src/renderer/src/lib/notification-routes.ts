import {
	CalendarDays,
	LayoutDashboard,
	Target,
	TrendingUp,
	Wallet,
	type LucideIcon,
} from 'lucide-react';
import type { NotificationTarget } from '../../../shared/notifications';

export const notificationRoutes = {
	overview: { to: '/', label: 'Přehled', icon: LayoutDashboard },
	goals: { to: '/goals', label: 'Cíle portfolia', icon: Target },
	dividends: { to: '/dividends', label: 'Dividendy', icon: CalendarDays },
	portu: { to: '/portu', label: 'Portu', icon: Wallet },
	stocks: { to: '/stocks', label: 'Akcie a pozice', icon: TrendingUp },
} satisfies Record<
	NotificationTarget,
	{ to: string; label: string; icon: LucideIcon }
>;

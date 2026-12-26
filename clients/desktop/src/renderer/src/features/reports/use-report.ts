import { useEffect, useState } from 'react';
import type { DashboardResult } from '../../../../shared/dashboard';
import type { DashboardSection } from '../dashboard/use-dashboard';

export function useReport<T, M extends string>(
	load: (year: number | null, mode: M) => Promise<DashboardResult<T>>,
	year: number | null,
	mode: M,
) {
	const [request, setRequest] = useState(0);
	const [completed, setCompleted] = useState<{
		year: number | null;
		mode: M;
		request: number;
		view: DashboardSection<T>;
	} | null>(null);

	useEffect(() => {
		let active = true;
		void load(year, mode)
			.catch((): DashboardResult<T> => ({ data: null, issue: 'network' }))
			.then((next) => {
				if (!active) return;
				setCompleted((previous) => ({
					year,
					mode,
					request,
					view: {
						// Only a refresh of the same report may retain older figures.
						data:
							next.data ??
							(previous?.year === year && previous.mode === mode
								? previous.view.data
								: null),
						issue: next.issue,
					},
				}));
			});
		return () => {
			active = false;
		};
	}, [load, year, mode, request]);
	const visible =
		completed?.year === year && completed.mode === mode ? completed : null;
	return {
		view: visible?.view,
		loading: visible?.request !== request,
		refresh: () => setRequest((value) => value + 1),
	};
}

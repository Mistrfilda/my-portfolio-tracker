import { useCallback, useEffect, useState } from 'react';
import type { DashboardResult } from '../../../../shared/dashboard';
import type { DashboardSection } from '../dashboard/use-dashboard';

export function useReport<T, M extends string>(
	load: (year: number | null, mode: M) => Promise<DashboardResult<T>>,
	year: number | null,
	mode: M,
) {
	return useResource(useCallback(() => load(year, mode), [load, year, mode]));
}

export function useResource<T>(load: () => Promise<DashboardResult<T>>) {
	const [request, setRequest] = useState(0);
	const [completed, setCompleted] = useState<{
		load: typeof load;
		request: number;
		view: DashboardSection<T>;
	} | null>(null);

	useEffect(() => {
		let active = true;
		void load()
			.catch((): DashboardResult<T> => ({ data: null, issue: 'network' }))
			.then((next) => {
				if (!active) return;
				setCompleted((previous) => ({
					load,
					request,
					view: {
						// Only a refresh of the same report may retain older figures.
						data:
							next.data ??
							(previous?.load === load ? previous.view.data : null),
						issue: next.issue,
					},
				}));
			});
		return () => {
			active = false;
		};
	}, [load, request]);
	const visible = completed?.load === load ? completed : null;
	return {
		view: visible?.view,
		loading: visible?.request !== request,
		refresh: () => setRequest((value) => value + 1),
	};
}

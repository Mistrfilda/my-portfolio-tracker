import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';

export function ReportPager({
	page,
	hasMore,
	onChange,
}: {
	page: number;
	hasMore: boolean;
	onChange: (page: number) => void;
}) {
	if (page === 1 && !hasMore) return null;
	return (
		<div className="flex items-center gap-3 text-xs">
			<Button
				aria-label="Předchozí stránka"
				variant="outline"
				size="icon-sm"
				disabled={page === 1}
				onClick={() => onChange(page - 1)}
			>
				<ChevronLeft aria-hidden="true" />
			</Button>
			Strana {page}
			<Button
				aria-label="Další stránka"
				variant="outline"
				size="icon-sm"
				disabled={!hasMore}
				onClick={() => onChange(page + 1)}
			>
				<ChevronRight aria-hidden="true" />
			</Button>
		</div>
	);
}

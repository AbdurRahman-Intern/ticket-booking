/** Toast notifications. `sonner` is a tiny notification library, not a UI framework. */
import { Toaster as Sonner } from 'sonner';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { useAppearance } from '@/hooks/use-appearance';

export function Toaster() {
    const { resolvedAppearance } = useAppearance();
    // Shows messages sent from Laravel with Inertia::flash('toast', ...).
    useFlashToast();

    return (
        <Sonner
            theme={resolvedAppearance}
            position="top-right"
            richColors
            closeButton
        />
    );
}

/**
 * Custom modal built on the browser's native <dialog> element, which already
 * gives us focus trapping, Escape-to-close and a backdrop for free.
 */
import { X } from 'lucide-react';
import {
    cloneElement,
    createContext,
    useContext,
    useEffect,
    useRef,
    useState,
} from 'react';
import type {
    ComponentProps,
    MouseEvent,
    ReactElement,
    ReactNode,
} from 'react';
import { cn } from '@/lib/utils';

const DialogContext = createContext<{
    open: boolean;
    setOpen: (open: boolean) => void;
}>({ open: false, setOpen: () => {} });

export function Dialog({
    open,
    onOpenChange,
    children,
}: {
    open?: boolean;
    onOpenChange?: (open: boolean) => void;
    children: ReactNode;
}) {
    const [inner, setInner] = useState(false);
    const isOpen = open ?? inner;
    const setOpen = (next: boolean) => {
        setInner(next);
        onOpenChange?.(next);
    };

    return (
        <DialogContext.Provider value={{ open: isOpen, setOpen }}>
            {children}
        </DialogContext.Provider>
    );
}

type Clickable = ReactElement<{ onClick?: (event: MouseEvent) => void }>;

function Toggle({ children, to }: { children: Clickable; to: boolean }) {
    const { setOpen } = useContext(DialogContext);

    return cloneElement(children, {
        onClick: (event: MouseEvent) => {
            children.props.onClick?.(event);
            setOpen(to);
        },
    });
}

export function DialogTrigger({
    children,
}: {
    children: Clickable;
    asChild?: boolean;
}) {
    return <Toggle to>{children}</Toggle>;
}
export function DialogClose({
    children,
}: {
    children: Clickable;
    asChild?: boolean;
}) {
    return <Toggle to={false}>{children}</Toggle>;
}

export function DialogContent({ className, children }: ComponentProps<'div'>) {
    const { open, setOpen } = useContext(DialogContext);
    const ref = useRef<HTMLDialogElement>(null);

    useEffect(() => {
        if (open && !ref.current?.open) {
            ref.current?.showModal();
        }
    }, [open]);

    if (!open) {
        return null;
    }

    return (
        <dialog
            ref={ref}
            onClose={() => setOpen(false)}
            className={cn(
                'm-auto max-h-[90vh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-2xl border border-line bg-surface p-6 text-ink shadow-2xl backdrop:bg-slate-950/50',
                className,
            )}
        >
            <button
                type="button"
                aria-label="Close"
                onClick={() => setOpen(false)}
                className="absolute top-4 right-4 cursor-pointer text-soft hover:text-ink"
            >
                <X className="size-4" />
            </button>
            <div className="grid gap-4">{children}</div>
        </dialog>
    );
}

export function DialogHeader({ className, ...props }: ComponentProps<'div'>) {
    return (
        <div
            className={cn('flex flex-col gap-1.5 pr-8', className)}
            {...props}
        />
    );
}
export function DialogFooter({ className, ...props }: ComponentProps<'div'>) {
    return (
        <div
            className={cn(
                'flex flex-col-reverse gap-2 sm:flex-row sm:justify-end',
                className,
            )}
            {...props}
        />
    );
}
export function DialogTitle({ className, ...props }: ComponentProps<'h2'>) {
    return <h2 className={cn('text-lg font-semibold', className)} {...props} />;
}
export function DialogDescription({
    className,
    ...props
}: ComponentProps<'p'>) {
    return <p className={cn('text-sm text-soft', className)} {...props} />;
}

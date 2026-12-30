import { reactive } from 'vue';

/**
 * Bestätigungen im Look der App statt window.confirm():
 *
 *   const confirm = useConfirm();
 *   if (!(await confirm({ title: 'Raum löschen?', destructive: true, confirmLabel: 'Ja, löschen' }))) return;
 *
 * Angezeigt wird der Dialog von <ConfirmHost />, das einmal in app.ts eingebunden ist.
 */
export interface ConfirmOptions {
    title: string;
    description?: string;
    confirmLabel?: string;
    cancelLabel?: string;
    destructive?: boolean;
}

export const confirmState = reactive({
    open: false,
    options: { title: '' } as ConfirmOptions,
    resolve: null as ((value: boolean) => void) | null,
});

export function settleConfirm(value: boolean) {
    const resolve = confirmState.resolve;
    confirmState.resolve = null;
    confirmState.open = false;
    resolve?.(value);
}

export function useConfirm() {
    return (options: ConfirmOptions) =>
        new Promise<boolean>((resolve) => {
            settleConfirm(false); // eine evtl. noch offene Frage gilt als abgebrochen
            confirmState.options = options;
            confirmState.resolve = resolve;
            confirmState.open = true;
        });
}

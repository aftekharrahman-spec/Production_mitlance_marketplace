import { useAppearance } from '@/hooks/use-appearance';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

export function Toaster(props: ToasterProps) {
    const { appearance } = useAppearance();

    return (
        <Sonner
            theme={appearance}
            position="top-right"
            richColors
            closeButton
            toastOptions={{
                classNames: {
                    toast: 'rounded-xl! border-border! shadow-lifted! font-sans!',
                },
            }}
            {...props}
        />
    );
}

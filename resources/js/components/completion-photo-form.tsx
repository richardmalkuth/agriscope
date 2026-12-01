import { usePage } from '@inertiajs/react';
import { Label } from '@/components/ui/label';
import { Button } from '@/components/ui/button';
import InputError from '@/components/input-error';

export default function CompletionPhotoForm({
    action,
    eventId,
    csrfToken,
    requiresCode,
    label = 'Open completion photo',
}: {
    action: string;
    eventId: number;
    csrfToken: string;
    requiresCode: boolean;
    label?: string;
}) {
    const { errors } = usePage().props;
    return (
        <form action={action} method="post" className="grid max-w-sm gap-2">
            <input type="hidden" name="_token" value={csrfToken} />
            {requiresCode && (
                <>
                    <Label htmlFor={`code-${eventId}`}>
                        Authenticator code
                    </Label>
                    <input
                        className="rounded-md border p-2"
                        id={`code-${eventId}`}
                        name="authenticator_code"
                        type="text"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        pattern="[0-9]{6}"
                        maxLength={6}
                        required
                    />
                    <InputError message={errors[`photo_code_${eventId}`]} />
                </>
            )}
            <Button type="submit" variant="outline" className="w-fit">
                {label}
            </Button>
        </form>
    );
}

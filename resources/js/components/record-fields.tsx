import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export default function RecordFields({
    nameLabel,
    codeLabel,
    name,
    code,
    errors,
}: {
    nameLabel: string;
    codeLabel?: string;
    name?: string;
    code?: string;
    errors: Record<string, string>;
}) {
    return (
        <>
            <Label htmlFor="name">{nameLabel}</Label>
            <Input
                id="name"
                name="name"
                defaultValue={name}
                maxLength={255}
                required
            />
            <InputError message={errors.name} />
            {codeLabel && (
                <>
                    <Label htmlFor="code">{codeLabel}</Label>
                    <Input
                        id="code"
                        name="code"
                        defaultValue={code}
                        maxLength={64}
                        required
                    />
                    <InputError message={errors.code} />
                </>
            )}
        </>
    );
}

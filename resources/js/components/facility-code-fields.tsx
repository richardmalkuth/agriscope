import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const fields = {
    packing_house_code: 'Packing House Code (column O)',
    production_ph_code: 'Production PH Code (column Q)',
} as const;

export default function FacilityCodeFields({
    site,
    errors,
}: {
    site?: Record<keyof typeof fields, string | null>;
    errors: Record<string, string>;
}) {
    return (
        <fieldset className="grid gap-2">
            <legend>Weekly production lookup</legend>
            <p className="text-sm text-muted-foreground">
                Enter both codes as printed in the workbook, including leading
                zeros, or leave both blank.
            </p>
            {(Object.keys(fields) as (keyof typeof fields)[]).map((field) => (
                <div key={field} className="grid gap-2">
                    <Label htmlFor={field}>{fields[field]}</Label>
                    <Input
                        id={field}
                        name={field}
                        maxLength={64}
                        defaultValue={site?.[field] ?? ''}
                    />
                    <InputError message={errors[field]} />
                </div>
            ))}
        </fieldset>
    );
}

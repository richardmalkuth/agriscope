import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';

export type CodedRecord = { id: number; name: string; code: string };

export default function PairedFarmSelect({
    farms,
    current,
    error,
}: {
    farms: CodedRecord[];
    current?: CodedRecord;
    error?: string;
}) {
    return (
        <>
            <Label htmlFor="paired_farm_id">Paired farm</Label>
            <select
                id="paired_farm_id"
                name="paired_farm_id"
                required
                defaultValue={current?.id ?? ''}
                className="h-9 rounded-md border bg-background px-3 text-sm"
            >
                {current ? (
                    <option value={current.id}>
                        {current.code} · {current.name}
                    </option>
                ) : (
                    <option value="" disabled>
                        Select an unpaired farm
                    </option>
                )}
                {farms.map((farm) => (
                    <option key={farm.id} value={farm.id}>
                        {farm.code} · {farm.name}
                    </option>
                ))}
            </select>
            <InputError message={error} />
        </>
    );
}

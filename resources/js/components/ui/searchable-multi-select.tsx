import { ChevronDown, Search } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Option = {
    value: string;
    label: string;
    details?: { label: string; value: string | number }[];
};

export function SearchableMultiSelect({
    name,
    label,
    searchLabel,
    options,
}: {
    name: string;
    label: string;
    searchLabel: string;
    options: Option[];
}) {
    const searchId = useId();
    const details = useRef<HTMLDetailsElement>(null);
    const summary = useRef<HTMLElement>(null);
    const [search, setSearch] = useState('');
    const [selected, setSelected] = useState<string[]>([]);
    const searchTerms = search.trim().toLowerCase().split(/\s+/);
    const matches = options.filter((option) =>
        searchTerms.every((term) => option.label.toLowerCase().includes(term)),
    );

    function close() {
        if (details.current) {
            details.current.open = false;
        }
        setSearch('');
        summary.current?.focus();
    }

    return (
        <>
            {selected.map((value) => (
                <input
                    key={value}
                    type="hidden"
                    name={`${name}[]`}
                    value={value}
                />
            ))}
            <details
                ref={details}
                className="group overflow-hidden rounded-lg border bg-background"
            >
                <summary
                    ref={summary}
                    className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-3 py-2 text-sm font-medium select-none hover:bg-muted/50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden"
                >
                    <span>{label}</span>
                    <span className="flex shrink-0 items-center gap-2">
                        {selected.length > 0 && (
                            <Badge variant="secondary">
                                {selected.length} selected
                            </Badge>
                        )}
                        <ChevronDown
                            aria-hidden="true"
                            className="size-4 text-muted-foreground transition-transform group-open:rotate-180"
                        />
                    </span>
                </summary>
                <div className="grid gap-3 border-t p-3">
                    <Label htmlFor={searchId} className="sr-only">
                        {searchLabel}
                    </Label>
                    <div className="relative">
                        <Search
                            aria-hidden="true"
                            className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            id={searchId}
                            type="search"
                            className="pl-9"
                            placeholder={searchLabel}
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                }
                            }}
                        />
                    </div>
                    {matches.length > 0 ? (
                        <ul className="max-h-64 divide-y overflow-y-auto rounded-md border">
                            {matches.map(
                                ({ value, label, details: optionDetails }) => (
                                    <li key={value}>
                                        <label className="flex cursor-pointer items-start gap-3 px-3 py-2.5 text-sm hover:bg-muted/60 has-checked:bg-muted/60">
                                            <input
                                                type="checkbox"
                                                className="mt-0.5 size-4 shrink-0 accent-primary"
                                                checked={selected.includes(
                                                    value,
                                                )}
                                                onChange={(event) => {
                                                    const checked =
                                                        event.target.checked;
                                                    setSelected((current) =>
                                                        checked
                                                            ? [
                                                                  ...current,
                                                                  value,
                                                              ]
                                                            : current.filter(
                                                                  (selection) =>
                                                                      selection !==
                                                                      value,
                                                              ),
                                                    );
                                                }}
                                            />
                                            <span className="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-x-3 gap-y-1.5">
                                                <span className="min-w-0 font-medium">
                                                    {label}
                                                </span>
                                                {optionDetails && (
                                                    <span className="flex flex-wrap gap-2 text-xs text-muted-foreground tabular-nums">
                                                        {optionDetails.map(
                                                            ({
                                                                label,
                                                                value,
                                                            }) => (
                                                                <span
                                                                    className="rounded bg-muted px-2 py-0.5"
                                                                    key={label}
                                                                >
                                                                    {label}{' '}
                                                                    <span className="font-semibold text-foreground">
                                                                        {value}
                                                                    </span>
                                                                </span>
                                                            ),
                                                        )}
                                                    </span>
                                                )}
                                            </span>
                                        </label>
                                    </li>
                                ),
                            )}
                        </ul>
                    ) : (
                        <p className="rounded-md border border-dashed p-3 text-sm text-muted-foreground">
                            No matching options.
                        </p>
                    )}
                    <Button
                        className="justify-self-end"
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={close}
                    >
                        Close
                    </Button>
                </div>
            </details>
            {selected.length > 0 && (
                <ul
                    aria-label="Selected options"
                    className="flex flex-wrap gap-1.5"
                >
                    {options
                        .filter(({ value }) => selected.includes(value))
                        .map(({ value, label }) => (
                            <li key={value}>
                                <Badge
                                    variant="secondary"
                                    className="whitespace-normal"
                                >
                                    {label}
                                </Badge>
                            </li>
                        ))}
                </ul>
            )}
        </>
    );
}

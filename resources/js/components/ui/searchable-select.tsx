import { Check, ChevronDown } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';

type Option = { value: string | number; label: string };

export function SearchableSelect({
    id,
    label,
    name,
    options,
    value,
    defaultValue = '',
    onValueChange,
    placeholder = 'Search options',
    required,
    disabled,
}: {
    id?: string;
    label?: string;
    name?: string;
    options: Option[];
    value?: string | number;
    defaultValue?: string | number;
    onValueChange?: (value: string) => void;
    placeholder?: string;
    required?: boolean;
    disabled?: boolean;
}) {
    const listId = useId();
    const input = useRef<HTMLInputElement>(null);
    const list = useRef<HTMLUListElement>(null);
    const [selection, setSelection] = useState(String(defaultValue));
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [activeIndex, setActiveIndex] = useState(-1);

    const selected = String(value ?? selection);
    const selectedOption = options.find(option => String(option.value) === selected);
    const terms = query.trim().toLowerCase().split(/\s+/);
    const matches = options.filter(option => terms.every(term => option.label.toLowerCase().includes(term)));
    const activeOption = open ? matches[activeIndex] : undefined;

    useEffect(() => {
        const form = input.current?.form;
        function reset() {
            setSelection(String(defaultValue));
            setOpen(false);
            setQuery('');
            setActiveIndex(-1);
        }
        form?.addEventListener('reset', reset);
        return () => form?.removeEventListener('reset', reset);
    }, [defaultValue]);

    useEffect(() => {
        if (activeOption) {
            list.current?.children[activeIndex]?.scrollIntoView({ block: 'nearest' });
        }
    }, [activeIndex, activeOption]);

    function close() {
        setOpen(false);
        setQuery('');
        setActiveIndex(-1);
    }

    function choose(option: Option) {
        const next = String(option.value);
        setSelection(next);
        close();
        onValueChange?.(next);
    }

    return (
        <div className="relative min-w-40">
            {name && <input type="hidden" disabled={disabled} name={name} value={selectedOption ? selected : ''} />}
            <Input
                ref={input}
                id={id}
                type="text"
                role="combobox"
                aria-label={label}
                aria-autocomplete="list"
                aria-expanded={open}
                aria-controls={open ? listId : undefined}
                aria-activedescendant={activeOption ? `${listId}-${activeIndex}` : undefined}
                autoComplete="off"
                required={required}
                disabled={disabled}
                onFocus={event => event.currentTarget.select()}
                value={open ? query : (selectedOption?.label ?? '')}
                placeholder={open ? placeholder : (selectedOption?.label ?? placeholder)}
                className="bg-background pr-8"
                onClick={() => setOpen(true)}
                onBlur={close}
                onChange={(event) => {
                    setOpen(true);
                    setQuery(event.target.value);
                    setActiveIndex(0);
                }}
                onKeyDown={(event) => {
                    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                        event.preventDefault();
                        setOpen(true);
                        const next = event.key === 'ArrowDown' ? activeIndex + 1 : (activeIndex < 0 ? matches.length - 1 : activeIndex - 1);
                        setActiveIndex(Math.max(0, Math.min(matches.length - 1, next)));
                    } else if (open && event.key === 'Enter') {
                        event.preventDefault();
                        if (activeOption) choose(activeOption);
                    } else if (open && event.key === 'Escape') {
                        event.preventDefault();
                        event.stopPropagation();
                        close();
                    }
                }}
            />
            <button
                type="button"
                tabIndex={-1}
                disabled={disabled}
                aria-label={open ? 'Hide options' : 'Show options'}
                className="absolute inset-y-0 right-0 flex w-8 items-center justify-center rounded-md text-muted-foreground hover:text-foreground"
                onMouseDown={event => event.preventDefault()}
                onClick={() => {
                    input.current?.focus();
                    if (open) close();
                    else setOpen(true);
                }}
            >
                <ChevronDown aria-hidden="true" className="size-4" />
            </button>
            {open && (
                <div className="absolute top-full z-30 mt-1 w-full rounded-md border bg-popover text-popover-foreground shadow-md">
                    <ul ref={list} id={listId} role="listbox" aria-label={label ?? placeholder} className="max-h-60 overflow-auto p-1">
                        {matches.map((option, index) => (
                            <li
                                key={option.value}
                                id={`${listId}-${index}`}
                                role="option"
                                aria-selected={String(option.value) === selected}
                                className={`flex cursor-pointer items-center justify-between gap-2 rounded-sm px-2 py-1.5 text-sm ${index === activeIndex ? 'bg-accent text-accent-foreground' : 'hover:bg-accent'}`}
                                onMouseDown={event => event.preventDefault()}
                                onClick={() => choose(option)}
                            >
                                {option.label}
                                {String(option.value) === selected && <Check aria-hidden="true" className="size-4 shrink-0" />}
                            </li>
                        ))}
                    </ul>
                    {matches.length === 0 && <p role="status" className="px-3 pb-2 text-sm text-muted-foreground">No matches</p>}
                </div>
            )}
        </div>
    );
}

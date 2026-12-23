import CalendarIcon from 'lucide-react/dist/esm/icons/calendar.js';
import { useState } from 'react';
import { useDateFormat } from '@/components/kit';
import { Input } from '@/components/ui/input';
import { formatDate, parseTypedDate } from '@/lib/dates';
import { cn } from '@/lib/utils';

/**
 * A date field in the user's date format. Browsers always show their own date fields
 * in the computer's language, so the date is typed as text here and the browser only
 * supplies the calendar: from the button, or from the whole field on touch screens.
 *
 * The value is YYYY-MM-DD, or the typed text while it isn't a full date, which the
 * server then refuses with a message under the field.
 */
export default function DateInput({
    id,
    value,
    onChange,
    min,
    max,
    required,
    disabled,
    className,
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    min?: string;
    max?: string;
    required?: boolean;
    disabled?: boolean;
    className?: string;
}) {
    const format = useDateFormat();
    // What is being typed, kept as typed until the field is left.
    const [draft, setDraft] = useState<string | null>(null);
    const isDate = /^\d{4}-\d{2}-\d{2}$/.test(value);

    return (
        <div className="relative">
            <Input
                id={id}
                type="text"
                placeholder={format}
                required={required}
                disabled={disabled}
                value={draft ?? formatDate(value, format)}
                onChange={(event) => {
                    const text = event.target.value;
                    setDraft(text);
                    onChange(parseTypedDate(text, format) ?? text.trim());
                }}
                onBlur={() => setDraft(null)}
                className={cn(className, 'pr-11')}
            />
            <CalendarIcon
                className={cn(
                    'pointer-events-none absolute top-1/2 right-3.5 size-5 -translate-y-1/2 text-muted-foreground',
                    disabled && 'opacity-50',
                )}
                strokeWidth={1.75}
                aria-hidden
            />
            <input
                type="date"
                tabIndex={-1}
                aria-label="Choose from a calendar"
                min={min}
                max={max}
                disabled={disabled}
                value={isDate ? value : ''}
                onChange={(event) => {
                    setDraft(null);
                    onChange(event.target.value);
                }}
                onClick={(event) => {
                    try {
                        event.currentTarget.showPicker();
                    } catch {
                        // Older browsers open the calendar by themselves.
                    }
                }}
                className="absolute inset-y-0 right-0 w-11 cursor-pointer opacity-0 disabled:cursor-default pointer-coarse:w-full"
            />
        </div>
    );
}

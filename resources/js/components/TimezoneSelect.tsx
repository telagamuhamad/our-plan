import { useMemo } from 'react';
import { Field, Select } from '@/components/ui';
import { INDONESIA_ZONES, otherZones, timezoneLabel, utcOffset } from '@/lib/timezone';

export interface TimezoneSelectProps {
    value: string;
    onChange: (zone: string) => void;
    label?: string;
    hint?: string;
    error?: string;
}

/** Select native (nyaman di HP): zona Indonesia di atas, sisanya urut abjad. */
export function TimezoneSelect({ value, onChange, label = 'Zona waktu', hint, error }: TimezoneSelectProps) {
    const others = useMemo(otherZones, []);
    const known = INDONESIA_ZONES.some((zone) => zone.value === value) || others.includes(value);

    return (
        <Field label={label} hint={hint} error={error}>
            {(field) => (
                <Select {...field} value={value} onChange={(event) => onChange(event.target.value)}>
                    {!known ? <option value={value}>{timezoneLabel(value)}</option> : null}
                    <optgroup label="Indonesia">
                        {INDONESIA_ZONES.map((zone) => (
                            <option key={zone.value} value={zone.value}>
                                {zone.label}
                            </option>
                        ))}
                    </optgroup>
                    <optgroup label="Negara lain">
                        {others.map((zone) => (
                            <option key={zone} value={zone}>
                                {timezoneLabel(zone)} {utcOffset(zone)}
                            </option>
                        ))}
                    </optgroup>
                </Select>
            )}
        </Field>
    );
}

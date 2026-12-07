import { useId, type InputHTMLAttributes, type ReactNode, type Ref, type SelectHTMLAttributes, type TextareaHTMLAttributes } from 'react';
import { cn } from '@/lib/cn';

const CONTROL =
    'block w-full min-h-12 rounded-[var(--radius-control)] bg-surface-2 px-4 text-text placeholder:text-muted ' +
    'outline-none ring-1 ring-inset ring-transparent transition-shadow focus:ring-2 focus:ring-primary ' +
    'aria-[invalid=true]:ring-danger disabled:opacity-60';

interface FieldProps {
    label: string;
    hint?: ReactNode;
    error?: string;
    children: (props: { id: string; 'aria-invalid': boolean; 'aria-describedby'?: string }) => ReactNode;
}

/** Label + kontrol + pesan bantuan/error yang terhubung untuk pembaca layar. */
export function Field({ label, hint, error, children }: FieldProps) {
    const id = useId();
    const describedBy = error ? `${id}-error` : hint ? `${id}-hint` : undefined;

    return (
        <div className="space-y-1.5">
            <label htmlFor={id} className="block text-sm font-medium text-text">
                {label}
            </label>
            {children({ id, 'aria-invalid': Boolean(error), 'aria-describedby': describedBy })}
            {error ? (
                <p id={`${id}-error`} role="alert" className="text-sm text-danger">
                    {error}
                </p>
            ) : hint ? (
                <p id={`${id}-hint`} className="text-sm text-muted">
                    {hint}
                </p>
            ) : null}
        </div>
    );
}

export interface InputProps extends InputHTMLAttributes<HTMLInputElement> {
    ref?: Ref<HTMLInputElement>;
}

export function Input({ className, ref, ...props }: InputProps) {
    return <input ref={ref} className={cn(CONTROL, className)} {...props} />;
}

export interface SelectProps extends SelectHTMLAttributes<HTMLSelectElement> {
    ref?: Ref<HTMLSelectElement>;
}

export function Select({ className, ref, ...props }: SelectProps) {
    return <select ref={ref} className={cn(CONTROL, 'appearance-none pr-10', className)} {...props} />;
}

export interface TextareaProps extends TextareaHTMLAttributes<HTMLTextAreaElement> {
    ref?: Ref<HTMLTextAreaElement>;
}

/** Area teks yang tingginya mengikuti isi (field-sizing), dengan batas tinggi. */
export function Textarea({ className, ref, rows = 3, ...props }: TextareaProps) {
    return (
        <textarea
            ref={ref}
            rows={rows}
            className={cn(CONTROL, 'max-h-[40dvh] resize-none py-3 leading-relaxed [field-sizing:content]', className)}
            {...props}
        />
    );
}

/** Input + Field dalam satu komponen untuk form sederhana. */
export function TextField({ label, hint, error, ref, ...props }: InputProps & { label: string; hint?: ReactNode; error?: string }) {
    return (
        <Field label={label} hint={hint} error={error}>
            {(field) => <Input ref={ref} {...field} {...props} />}
        </Field>
    );
}

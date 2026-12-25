import { Button, cn, Dialog, Input, Spinner, toast } from '@pterodactyl/sdk';
import { useId, type ButtonHTMLAttributes, type ComponentProps, type ReactNode } from 'react';
import { useWords } from './words';

/** Loading and "did not work", the same everywhere. */
export function Pending({ error, again }: { error: unknown; again: () => void }) {
    const { t, problem } = useWords();
    return error ? (
        <div role='alert' className='hookx-problem'>
            <p>{problem(error)}</p>
            <Button isSecondary color='grey' onClick={again}>
                {t('again')}
            </Button>
        </div>
    ) : (
        <div className='hookx-waiting'>
            <Spinner />
        </div>
    );
}

export const Wrong = ({ error }: { error: unknown }) => {
    const { problem } = useWords();
    return error ? (
        <p role='alert' className='hookx-wrong'>
            {problem(error)}
        </p>
    ) : null;
};

export type Tone = 'good' | 'bad' | 'warn' | 'busy' | 'off';

/** A small dot in front of a word. The word says it, the colour only helps. */
export const Dot = ({ tone }: { tone: Tone }) => <span aria-hidden className={cn('hookx-dot', `hookx-dot-${tone}`)} />;

/** A button that is only its sign, without a box around it. */
export const Plain = ({ label, className, ...rest }: { label: string } & ButtonHTMLAttributes<HTMLButtonElement>) => (
    <button type='button' aria-label={label} title={label} className={cn('hookx-plain', className)} {...rest} />
);

export function Field({ label, help, wrong, children }: { label: string; help?: ReactNode; wrong?: string; children: (id: string, described: string | undefined) => ReactNode }) {
    const id = useId();
    const about = [help && `${id}-about`, wrong && `${id}-wrong`].filter(Boolean).join(' ') || undefined;
    return (
        <div className='hookx-field' data-wrong={wrong ? true : undefined}>
            <label htmlFor={id}>{label}</label>
            {children(id, about)}
            {wrong && (
                <p id={`${id}-wrong`} role='alert' className='hookx-wrong'>
                    {wrong}
                </p>
            )}
            {help && (
                <p id={`${id}-about`} className='hookx-quiet'>
                    {help}
                </p>
            )}
        </div>
    );
}

/** After the sentences stand there: to the first field that has one. */
export const toWrong = (form: HTMLElement | null) => requestAnimationFrame(() => form?.querySelector<HTMLElement>('[data-wrong] :is(input, button, select)')?.focus());

/** One or several of a few, as small buttons. The chosen ones have the edge in the accent colour. */
export function Picks<T extends string | number>({ label, options, picked, onPick, one }: { label: string; options: { value: T; label: string; disabled?: boolean; why?: string }[]; picked: T[]; onPick: (value: T) => void; one?: boolean }) {
    return (
        <div role={one ? 'radiogroup' : 'group'} aria-label={label} className='hookx-picks'>
            {options.map(({ value, label, disabled, why }) => {
                const on = picked.includes(value);
                return (
                    <button key={value} type='button' {...(one ? { role: 'radio', 'aria-checked': on } : { 'aria-pressed': on })} data-on={on || undefined} disabled={disabled} title={why} onClick={() => onPick(value)}>
                        {label}
                    </button>
                );
            })}
        </div>
    );
}

/** A dialog of the panel in the direction of the language. */
export function Box({ children, title, description, ...rest }: ComponentProps<typeof Dialog>) {
    const { dir } = useWords();
    return (
        <Dialog title={<span dir={dir} className='hookx-turn'>{title}</span>} description={description && <span dir={dir} className='hookx-turn hookx-quiet'>{description}</span>} {...rest}>
            <div dir={dir} className='hookx-box'>
                {children}
            </div>
        </Dialog>
    );
}

/** One of the switches of a list. */
export const Check = ({ on, onTurn, children }: { on: boolean; onTurn: () => void; children: ReactNode }) => (
    <button type='button' role='checkbox' aria-checked={on} data-on={on || undefined} className='hookx-check' onClick={onTurn}>
        {children}
    </button>
);

export function useCopy() {
    const { t } = useWords();
    return async (text: string) => {
        try {
            await navigator.clipboard.writeText(text);
            toast.success(t('copied'));
        } catch {
            toast.error(t('by_hand'));
        }
    };
}

/** An address or a key: whole, to be marked and to be copied. */
export function Copied({ label, help, value }: { label: string; help?: ReactNode; value: string }) {
    const { t } = useWords();
    const copy = useCopy();
    return (
        <Field label={label} help={help}>
            {(id, about) => (
                <div className='hookx-copied'>
                    <Input id={id} aria-describedby={about} readOnly dir='ltr' value={value} onFocus={(event) => event.target.select()} />
                    <Button isSecondary color='grey' onClick={() => void copy(value)}>{t('copy')}</Button>
                </div>
            )}
        </Field>
    );
}

/** Code and messages: left to right in every language, in a frame that scrolls by itself. */
export function Code({ text, label }: { text: string; label: string }) {
    const { t } = useWords();
    const copy = useCopy();
    return (
        <div className='hookx-code'>
            <pre dir='ltr' tabIndex={0} aria-label={label}>{text}</pre>
            <button type='button' className='hookx-link' onClick={() => void copy(text)}>{t('copy')}</button>
        </div>
    );
}

/** A question before something that cannot be taken back. */
export function Sure({ title, about, word, danger, busy, error, onYes, onClose }: { title: string; about: string; word: string; danger?: boolean; busy: boolean; error: unknown; onYes: () => void; onClose: () => void }) {
    const { t } = useWords();
    return (
        <Box open onClose={onClose} title={title} description={about}>
            <div className='hookx-form'>
                <Wrong error={error} />
                <div className='hookx-ends'>
                    <Button isSecondary color='grey' onClick={onClose}>{t('cancel')}</Button>
                    <Button color={danger ? 'red' : undefined} isLoading={busy} onClick={onYes}>{word}</Button>
                </div>
            </div>
        </Box>
    );
}

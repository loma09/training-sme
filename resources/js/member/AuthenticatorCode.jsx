import { useState } from 'react';

const length = 6;

export default function AuthenticatorCode({ ref, id = 'code', value, onChange, error, autoFocus = false, readOnly = false }) {
    const [cursor, setCursor] = useState(0);
    const errorId = `${id}-error`;

    function update(raw) {
        const digits = raw.replace(/[^0-9]/g, '').slice(0, length);
        onChange(digits);
        setCursor(digits.length);
    }

    function selectDigit(event) {
        const field = event.currentTarget;
        const bounds = field.getBoundingClientRect();
        const index = Math.floor((event.clientX - bounds.left) / bounds.width * length);
        const position = Math.max(0, Math.min(index, value.length));
        field.setSelectionRange(position, position + 1);
    }

    return <div className="auth-code">
        <label htmlFor={id}>Kode verifikasi</label>
        <div className="auth-code-field">
            <input ref={ref} id={id} name="code" type="text" dir="ltr"
                inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}"
                maxLength={length} required autoFocus={autoFocus} readOnly={readOnly}
                aria-invalid={Boolean(error)} aria-describedby={error ? errorId : undefined}
                value={value} onChange={event => update(event.target.value)}
                onClick={selectDigit}
                onSelect={event => setCursor(event.currentTarget.selectionStart)}
                onPaste={event => {
                    event.preventDefault();
                    const pasted = event.clipboardData.getData('text').replace(/[\s-]/g, '');
                    if (!readOnly && /^[0-9]{1,6}$/.test(pasted)) update(pasted);
                }} />
            <div className="auth-code-digits" aria-hidden="true">
                {Array.from({ length }, (_, index) => <span key={index}
                    className={index === Math.min(cursor, value.length, length - 1) ? 'is-current' : undefined}>
                    {value[index]}
                </span>)}
            </div>
        </div>
        {error && <p id={errorId} role="alert" className="form-error">{error}</p>}
    </div>;
}

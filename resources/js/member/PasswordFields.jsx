import { useMemo } from 'react';
import zxcvbn from 'zxcvbn';

const requirements = [
    ['Minimal 10 karakter', (value) => [...value].length >= 10],
    ['Huruf besar', (value) => /\p{Lu}/u.test(value)],
    ['Huruf kecil', (value) => /\p{Ll}/u.test(value)],
    ['Angka', (value) => /[0-9]/.test(value)],
    ['Simbol, misalnya ! atau #', (value) => /[\p{P}\p{S}]/u.test(value)],
];

const levels = ['Belum diisi', 'Lemah', 'Cukup', 'Kuat', 'Sangat kuat'];

export default function PasswordFields({ form }) {
    const { password, password_confirmation: confirmation } = form.data;
    const completed = requirements.map(([, check]) => check(password));
    const { email } = form.data;
    const level = useMemo(() => {
        if (!password) return 0;

        const knownWords = ['otsuka', 'training sme', 'pelatihan', 'katasandi'];
        if (email) knownWords.push(email.split('@')[0]);

        const { score } = zxcvbn(password.slice(0, 72), knownWords);
        return Math.max(1, score);
    }, [password, email]);

    return (
        <>
            <div className="password-field">
                <label htmlFor="password">Kata sandi baru</label>
                <input id="password" name="password" type="password" autoComplete="new-password"
                    required minLength={10} value={password}
                    onChange={(event) => {
                        form.setData('password', event.target.value);
                        form.clearErrors('password');
                    }}
                    aria-invalid={form.errors.password ? true : undefined}
                    aria-describedby={form.errors.password ? 'password-rules password-error' : 'password-rules'}
                />
                {form.errors.password && <p id="password-error" className="form-error" role="alert">{form.errors.password}</p>}
                <div className="password-strength" data-level={level}>
                    <div className="password-strength-caption">
                        <span id="password-strength-label">Perkiraan kekuatan</span>
                        <strong aria-live="polite">{levels[level]}</strong>
                    </div>
                    <div className="password-strength-bar" role="meter" aria-labelledby="password-strength-label"
                        aria-valuemin={0} aria-valuemax={4} aria-valuenow={level} aria-valuetext={levels[level]}>
                        {[1, 2, 3, 4].map((step) => <span key={step} data-filled={step <= level} />)}
                    </div>
                </div>
                <ul id="password-rules" className="password-rules">
                    {requirements.map(([label], index) => (
                        <li key={label} data-met={completed[index]}>
                            <span className="password-rule-mark" aria-hidden="true">{completed[index] ? '✓' : '○'}</span>
                            <span>{label}</span>
                        </li>
                    ))}
                </ul>
            </div>
            <div className="password-field">
                <label htmlFor="password_confirmation">Konfirmasi kata sandi</label>
                <input id="password_confirmation" name="password_confirmation" type="password" autoComplete="new-password"
                    required minLength={10} value={confirmation}
                    onChange={(event) => {
                        form.setData('password_confirmation', event.target.value);
                        form.clearErrors('password');
                    }}
                />
            </div>
        </>
    );
}

/*
 * Forgetting a password, in two pages:
 *
 *   /forgot-password           ForgotPassword  - type your email; the server emails you a link
 *   /reset-password?token=...  ResetPassword   - the page that link opens; choose a new password
 *
 * The long random "token" in the link is the proof that you can read that inbox.
 * This page only passes it to the server; the server checks it (see backend/src/routes/password.php).
 */
import { useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { api } from '../api.js';
import { FieldError, FormAlert, errorProps } from '../components/ui.jsx';
import { useFocusFirstError, useTitle } from '../hooks.js';

export function ForgotPassword() {
    useTitle('Forgot password');
    const [email, setEmail] = useState('');
    const [failure, setFailure] = useState({ message: '', errors: {} });
    const [sentMessage, setSentMessage] = useState('');
    const [busy, setBusy] = useState(false);
    useFocusFirstError(failure.errors);

    async function submit(event) {
        event.preventDefault();
        setBusy(true);
        setFailure({ message: '', errors: {} });
        try {
            const answer = await api.post('/api/password/forgot', { email });
            setSentMessage(answer.message); // the same message whether or not the email has an account
        } catch (error) {
            setFailure({ message: error.message, errors: error.errors });
        }
        setBusy(false);
    }

    return (
        <div className="container page-form">
            <div className="card form-card">
                <h1>Forgot your password?</h1>
                <p className="muted">Enter the email you signed up with and we will send you a link to choose a new password.</p>

                {sentMessage && <p className="flash flash-info" role="status">{sentMessage}</p>}
                <FormAlert message={failure.message} />

                {/* noValidate: the server checks the email and explains any problem. */}
                <form className="stack" onSubmit={submit} noValidate>
                    <div className="field">
                        <label htmlFor="email">Email</label>
                        <input id="email" type="email" autoComplete="email" value={email} onChange={(event) => setEmail(event.target.value)} {...errorProps(failure.errors, 'email')} />
                        <FieldError errors={failure.errors} field="email" />
                    </div>
                    <button className="button button-primary" type="submit" disabled={busy}>Send reset link</button>
                </form>

                <p className="muted small">Remembered it? <Link to="/login">Back to sign in</Link>.</p>
            </div>
        </div>
    );
}

export function ResetPassword() {
    useTitle('Choose a new password');
    const [params] = useSearchParams();
    const navigate = useNavigate();
    const token = params.get('token') || '';
    const [form, setForm] = useState({ password: '', password_confirm: '' });
    const [failure, setFailure] = useState({ message: '', errors: {} });
    const [busy, setBusy] = useState(false);
    useFocusFirstError(failure.errors);

    async function submit(event) {
        event.preventDefault();
        setBusy(true);
        try {
            const answer = await api.post('/api/password/reset', { token, ...form });
            navigate('/login', { state: { notice: answer.message } }); // the Login page shows this message
        } catch (error) {
            setFailure({ message: error.message, errors: error.errors });
            setBusy(false);
        }
    }

    const set = (field) => (event) => setForm({ ...form, [field]: event.target.value });
    const errors = failure.errors;

    if (!token) {
        return (
            <div className="container page-form">
                <div className="card form-card">
                    <h1>This link is not complete</h1>
                    <p className="muted">Open the link from your email again, or <Link to="/forgot-password">ask for a new one</Link>.</p>
                </div>
            </div>
        );
    }

    return (
        <div className="container page-form">
            <div className="card form-card">
                <h1>Choose a new password</h1>
                <FormAlert message={failure.message} />
                {failure.message.includes('reset link') && (
                    <p className="muted small"><Link to="/forgot-password">Ask for a new link</Link>.</p>
                )}

                <form className="stack" onSubmit={submit} noValidate>
                    <div className="field">
                        <label htmlFor="password">New password</label>
                        <input id="password" type="password" autoComplete="new-password" value={form.password} onChange={set('password')} {...errorProps(errors, 'password')} />
                        <p className="hint">At least 10 characters.</p>
                        <FieldError errors={errors} field="password" />
                    </div>
                    <div className="field">
                        <label htmlFor="password_confirm">Repeat new password</label>
                        <input id="password_confirm" type="password" autoComplete="new-password" value={form.password_confirm} onChange={set('password_confirm')} {...errorProps(errors, 'password_confirm')} />
                        <FieldError errors={errors} field="password_confirm" />
                    </div>
                    <button className="button button-primary" type="submit" disabled={busy}>Change password</button>
                </form>
            </div>
        </div>
    );
}

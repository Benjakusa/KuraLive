import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import QRCode from 'react-qr-code';
import { FaArrowLeft, FaEnvelope, FaHome, FaLock, FaMoon, FaSun, FaUser, FaUserShield, FaUserTie } from 'react-icons/fa';
import { useAuth } from '../contexts/AuthContext';
import { useTheme } from '../contexts/ThemeContext';
import api from '../lib/api';

const Login = () => {
    const [stage, setStage] = useState('choose');
    const [role, setRole] = useState(null);
    const isLogin = stage !== 'manager-signup';
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [name, setName] = useState('');
    const [challenge, setChallenge] = useState('');
    const [enrollment, setEnrollment] = useState(null);
    const [code, setCode] = useState('');
    const [error, setError] = useState('');
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [showForgotPassword, setShowForgotPassword] = useState(false);
    const [resetEmail, setResetEmail] = useState('');
    const [resetSent, setResetSent] = useState(false);
    const { login, signup, completeAdminMfa } = useAuth();
    const { darkMode, toggleTheme } = useTheme();
    const navigate = useNavigate();

    const getRedirectPath = (user) => {
        if (user?.force_password_reset) return '/reset-password';
        if (user?.role === 'admin' || user?.role === 'superadmin') return '/admin';
        return user?.role === 'manager' ? '/manager' : '/agent';
    };

    const beginLogin = (selectedRole) => {
        setRole(selectedRole);
        setStage(selectedRole === 'admin' ? 'admin-login' : 'tenant-role');
        setError('');
    };

    const handleSubmit = async (event) => {
        event.preventDefault();
        setError('');
        setIsSubmitting(true);
        try {
            if (stage === 'mfa') {
                const user = await completeAdminMfa(challenge, code);
                navigate(getRedirectPath(user));
                return;
            }
            const user = isLogin
                ? await login(email, password, role)
                : await signup(email, password, role, name);
            if (user?.mfa_required) {
                setChallenge(user.challenge);
                setEnrollment(user.enrollment);
                setCode('');
                setStage('mfa');
                return;
            }
            navigate(getRedirectPath(user));
        } catch (submitError) {
            setError(submitError.message || 'Unable to sign in');
        } finally {
            setIsSubmitting(false);
        }
    };

    const handleForgotPassword = async (event) => {
        event.preventDefault();
        setIsSubmitting(true);
        setError('');
        try {
            await api.forgotPassword(resetEmail);
            setResetSent(true);
        } catch (resetError) {
            setError(resetError.message || 'Failed to send reset link');
        } finally {
            setIsSubmitting(false);
        }
    };

    const goBack = () => {
        setError('');
        setShowForgotPassword(false);
        setResetSent(false);
        if (stage === 'mfa') {
            setStage('admin-login');
            setEnrollment(null);
            setChallenge('');
            return;
        }
        if (stage === 'tenant-role' || stage === 'admin-login') {
            setStage('choose');
            return;
        }
        setStage('tenant-role');
    };

    const fieldStyle = { paddingLeft: '3rem' };

    return (
        <main style={{ display: 'flex', minHeight: '100vh', alignItems: 'center', justifyContent: 'center', backgroundColor: 'var(--color-bg)', padding: 'var(--space-4)' }}>
            <section className="card" style={{ width: '100%', maxWidth: 440, padding: 'var(--space-8) var(--space-6)' }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 'var(--space-4)' }}>
                    <Link to="/" style={{ color: 'var(--color-text-muted)', textDecoration: 'none', display: 'inline-flex', alignItems: 'center', gap: 8, fontSize: '0.9rem' }}><FaHome /> Return to Homepage</Link>
                    <button type="button" onClick={toggleTheme} aria-label={`Switch to ${darkMode ? 'light' : 'dark'} mode`} title={`Switch to ${darkMode ? 'light' : 'dark'} mode`} style={{ width: 40, height: 40, display: 'grid', placeItems: 'center', border: '1px solid var(--color-border)', borderRadius: 'var(--radius-md)', background: 'var(--color-surface)', color: 'var(--color-text-main)', cursor: 'pointer' }}>
                        {darkMode ? <FaSun /> : <FaMoon />}
                    </button>
                </div>
                <header style={{ textAlign: 'center', margin: 'var(--space-7) 0 var(--space-6)' }}>
                    <h1 style={{ fontSize: '2rem', margin: 0 }}><span style={{ background: 'linear-gradient(135deg, var(--teal), var(--aqua))', WebkitBackgroundClip: 'text', WebkitTextFillColor: 'transparent' }}>Uchaguzi</span><span style={{ color: '#e5de00' }}>360</span></h1>
                    <p style={{ color: 'var(--color-text-muted)', marginBottom: 0 }}>Campaign Management Platform</p>
                </header>

                {stage !== 'choose' && (stage !== 'mfa' || !enrollment) && (
                    <button type="button" onClick={goBack} style={{ background: 'none', border: 0, color: 'var(--teal)', cursor: 'pointer', display: 'inline-flex', gap: 8, alignItems: 'center', padding: '0 0 var(--space-4)' }}><FaArrowLeft /> Back</button>
                )}

                {error && <div role="alert" style={{ backgroundColor: 'var(--danger-light)', color: 'var(--danger)', padding: 'var(--space-3)', borderRadius: 'var(--radius-md)', marginBottom: 'var(--space-5)', fontSize: '0.9rem' }}>{error}</div>}

                {stage === 'choose' && <div style={{ display: 'grid', gap: 'var(--space-3)' }}>
                    <h2 style={{ margin: '0 0 var(--space-2)', fontSize: '1.2rem' }}>Choose your sign in</h2>
                    <button className="btn btn-primary" type="button" onClick={() => beginLogin('admin')} style={{ width: '100%', padding: 'var(--space-4)', display: 'flex', justifyContent: 'center', alignItems: 'center', gap: 10 }}><FaUserShield /> Admin</button>
                    <button className="btn" type="button" onClick={() => beginLogin('tenant')} style={{ width: '100%', padding: 'var(--space-4)', display: 'flex', justifyContent: 'center', alignItems: 'center', gap: 10, border: '1px solid var(--color-border)' }}><FaUserTie /> Tenant</button>
                </div>}

                {stage === 'tenant-role' && <div style={{ display: 'grid', gap: 'var(--space-3)' }}>
                    <h2 style={{ margin: '0 0 var(--space-2)', fontSize: '1.2rem' }}>Choose tenant role</h2>
                    <button className="btn btn-primary" type="button" onClick={() => { setRole('agent'); setStage('agent-login'); }} style={{ width: '100%', padding: 'var(--space-4)' }}><FaUserShield /> Agent</button>
                    <button className="btn" type="button" onClick={() => { setRole('manager'); setStage('manager-login'); }} style={{ width: '100%', padding: 'var(--space-4)', border: '1px solid var(--color-border)' }}><FaUserTie /> Manager</button>
                </div>}

                {['admin-login', 'agent-login', 'manager-login', 'manager-signup'].includes(stage) && <>
                    <h2 style={{ margin: '0 0 var(--space-5)', fontSize: '1.2rem' }}>{stage === 'admin-login' ? 'Admin sign in' : stage === 'agent-login' ? 'Agent sign in' : stage === 'manager-signup' ? 'Create manager account' : 'Manager sign in'}</h2>
                    {(stage === 'manager-login' || stage === 'manager-signup') && <div style={{ display: 'flex', gap: 'var(--space-2)', marginBottom: 'var(--space-5)' }}>
                        <button type="button" onClick={() => { setStage('manager-login'); setError(''); }} className={stage === 'manager-login' ? 'btn btn-primary' : 'btn'} style={{ flex: 1 }}>Sign in</button>
                        <button type="button" onClick={() => { setStage('manager-signup'); setError(''); }} className={stage === 'manager-signup' ? 'btn btn-primary' : 'btn'} style={{ flex: 1 }}>Create account</button>
                    </div>}
                    {showForgotPassword ? <form onSubmit={handleForgotPassword}>
                        {resetSent ? <p>If the email exists, a reset link has been sent.</p> : <><label htmlFor="reset-email">Email address</label><input id="reset-email" className="input" type="email" required value={resetEmail} onChange={(event) => setResetEmail(event.target.value)} /><button className="btn btn-primary" type="submit" disabled={isSubmitting} style={{ width: '100%', marginTop: 'var(--space-4)' }}>{isSubmitting ? 'Sending…' : 'Send reset link'}</button></>}
                    </form> : <form onSubmit={handleSubmit} style={{ display: 'grid', gap: 'var(--space-4)' }}>
                        {!isLogin && <div style={{ position: 'relative' }}><FaUser style={{ position: 'absolute', left: '1rem', top: '50%', transform: 'translateY(-50%)', color: 'var(--color-text-muted)' }} /><input className="input" style={fieldStyle} type="text" autoComplete="name" placeholder="Full name" value={name} onChange={(event) => setName(event.target.value)} required /></div>}
                        <div style={{ position: 'relative' }}><FaEnvelope style={{ position: 'absolute', left: '1rem', top: '50%', transform: 'translateY(-50%)', color: 'var(--color-text-muted)' }} /><input className="input" style={fieldStyle} type="email" autoComplete="username" placeholder="Email address" value={email} onChange={(event) => setEmail(event.target.value)} required /></div>
                        <div style={{ position: 'relative' }}><FaLock style={{ position: 'absolute', left: '1rem', top: '50%', transform: 'translateY(-50%)', color: 'var(--color-text-muted)' }} /><input className="input" style={fieldStyle} type="password" autoComplete={isLogin ? 'current-password' : 'new-password'} placeholder="Password" value={password} onChange={(event) => setPassword(event.target.value)} required /></div>
                        {isLogin && stage !== 'admin-login' && <button type="button" onClick={() => { setResetEmail(email); setShowForgotPassword(true); }} style={{ background: 'none', border: 0, color: 'var(--teal)', cursor: 'pointer', justifySelf: 'end' }}>Forgot password?</button>}
                        <button className="btn btn-primary" type="submit" disabled={isSubmitting} style={{ width: '100%', padding: 'var(--space-3)' }}>{isSubmitting ? 'Processing…' : isLogin ? 'Sign in' : 'Create account'}</button>
                    </form>}
                </>}

                {stage === 'mfa' && <div>
                    <h2 style={{ margin: '0 0 var(--space-3)', fontSize: '1.2rem' }}>{enrollment ? 'Set up your authenticator app' : 'Authenticator verification'}</h2>
                    {enrollment ? <>
                        <p style={{ color: 'var(--color-text-muted)', lineHeight: 1.5 }}>Scan this QR code with an authenticator app, or enter the setup key manually. Then enter the current six digit code to finish enabling admin MFA.</p>
                        <div style={{ background: 'white', padding: 12, width: 180, margin: '0 auto var(--space-4)' }}><QRCode value={enrollment.otpauth_url} size={156} style={{ width: '100%', height: 'auto' }} /></div>
                        <p style={{ overflowWrap: 'anywhere', fontSize: '0.8rem' }}><strong>Setup key:</strong> {enrollment.secret}</p>
                    </> : <p style={{ color: 'var(--color-text-muted)' }}>Enter the current six digit code from your authenticator app.</p>}
                    <form onSubmit={handleSubmit} style={{ display: 'grid', gap: 'var(--space-4)' }}>
                        <input className="input" aria-label="Authenticator code" inputMode="numeric" autoComplete="one-time-code" placeholder="000000" value={code} onChange={(event) => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))} maxLength={6} required />
                        <button className="btn btn-primary" type="submit" disabled={isSubmitting || code.length !== 6} style={{ width: '100%', padding: 'var(--space-3)' }}>{isSubmitting ? 'Verifying…' : enrollment ? 'Verify and enable MFA' : 'Verify and sign in'}</button>
                    </form>
                </div>}
            </section>
        </main>
    );
};

export default Login;

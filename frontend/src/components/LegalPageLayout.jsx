import { Link } from 'react-router-dom';

const LegalPageLayout = ({ title, updated, children }) => (
    <main style={{ minHeight: '100vh', padding: '2rem 1rem 5rem', background: 'var(--color-bg)', color: 'var(--color-text-main)' }}>
        <article className="card" style={{ maxWidth: 900, margin: '0 auto', padding: 'clamp(1.5rem, 5vw, 3rem)' }}>
            <Link to="/" style={{ color: 'var(--teal)' }}>← Back to Uchaguzi360</Link>
            <header style={{ margin: '2rem 0' }}>
                <p style={{ color: 'var(--teal)', fontWeight: 700, marginBottom: '0.5rem' }}>Lakenode Technologies</p>
                <h1 style={{ marginBottom: '0.75rem' }}>{title}</h1>
                <p style={{ color: 'var(--color-text-muted)' }}>Last updated: {updated}</p>
            </header>
            <div className="legal-copy">{children}</div>
            <footer style={{ borderTop: '1px solid var(--color-border)', marginTop: '2.5rem', paddingTop: '1.5rem', color: 'var(--color-text-muted)' }}>
                Questions? Contact Lakenode Technologies on <a href="https://wa.me/254751346620" target="_blank" rel="noopener noreferrer" style={{ color: 'var(--teal)' }}>WhatsApp: 0751 346 620</a>.
            </footer>
        </article>
        <style>{`.legal-copy h2 { margin: 2rem 0 0.75rem; font-size: 1.2rem; } .legal-copy p, .legal-copy li { color: var(--color-text-muted); line-height: 1.75; } .legal-copy ul { padding-left: 1.4rem; margin: 0.75rem 0; } .legal-copy a { color: var(--teal); text-decoration: underline; }`}</style>
    </main>
);

export default LegalPageLayout;

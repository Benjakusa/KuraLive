import { FaWhatsapp } from 'react-icons/fa';

const WhatsAppWidget = () => (
    <a
        href="https://wa.me/254751346620?text=Hi%2C%20I%20would%20like%20to%20learn%20about%20Uchaguzi360."
        target="_blank"
        rel="noopener noreferrer"
        aria-label="Chat with Lakenode Technologies on WhatsApp"
        title="Chat with us on WhatsApp"
        style={{
            position: 'fixed',
            right: 'max(1.25rem, env(safe-area-inset-right))',
            bottom: 'max(1.25rem, env(safe-area-inset-bottom))',
            zIndex: 1500,
            width: 60,
            height: 60,
            display: 'grid',
            placeItems: 'center',
            borderRadius: '50%',
            background: '#16834a',
            color: '#ffffff',
            boxShadow: '0 8px 24px rgba(0, 0, 0, 0.42)',
            fontSize: '2rem',
        }}
    >
        <FaWhatsapp aria-hidden="true" />
    </a>
);

export default WhatsAppWidget;

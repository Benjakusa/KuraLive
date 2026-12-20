-- Contact table required by routes/contacts_routes.py and the production
-- indexes in migration_production.sql. Keep this migration safe on reruns.
CREATE TABLE IF NOT EXISTS sms_contacts (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v7(),
    manager_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    phone VARCHAR(32) NOT NULL,
    name VARCHAR(200),
    county VARCHAR(100),
    constituency VARCHAR(100),
    ward VARCHAR(100),
    polling_station VARCHAR(150),
    group_label VARCHAR(150) NOT NULL DEFAULT 'Imported Contacts',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT uq_sms_contacts_manager_phone UNIQUE (manager_id, phone)
);

CREATE INDEX IF NOT EXISTS idx_sms_contacts_manager_group
    ON sms_contacts(manager_id, group_label);

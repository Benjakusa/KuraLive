-- Safe fixes required for clean and existing installations.
ALTER TABLE users
    ALTER COLUMN admin_secret TYPE VARCHAR(255);

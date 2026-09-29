-- Apply after phase1.sql. Existing staff accounts and firm customers stay intact.
BEGIN;
SET LOCAL search_path TO mlms_phase1;
ALTER TABLE users ALTER COLUMN firm_id DROP NOT NULL;
DO $$ BEGIN
 IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conrelid='users'::regclass AND conname='users_account_scope') THEN
  ALTER TABLE users ADD CONSTRAINT users_account_scope CHECK ((role='Customer' AND firm_id IS NULL) OR (role<>'Customer' AND firm_id IS NOT NULL)) NOT VALID;
 END IF;
END $$;
-- NOT VALID preserves any historical firm-bound Customer accounts until explicitly migrated.
CREATE TABLE IF NOT EXISTS customer_profiles (
 user_id bigint PRIMARY KEY REFERENCES users(id),
 name varchar(150) NOT NULL, email varchar(254) NOT NULL, phone varchar(20) NOT NULL,
 nid varchar(16) NOT NULL UNIQUE CHECK (nid ~ '^[0-9]{16}$'), dob date NOT NULL,
 physicaladdress varchar(500) NOT NULL,
 selected_firm_id bigint REFERENCES firms(id), created_at timestamptz NOT NULL DEFAULT now()
);
ALTER TABLE customers ADD COLUMN IF NOT EXISTS user_id bigint REFERENCES users(id);
CREATE UNIQUE INDEX IF NOT EXISTS customers_firm_user_unique ON customers(firm_id,user_id);
COMMIT;

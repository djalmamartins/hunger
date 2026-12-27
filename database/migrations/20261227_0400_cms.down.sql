ALTER TABLE leads DROP FOREIGN KEY fk_leads_tenant, DROP COLUMN notes, DROP COLUMN tenant_id, DROP COLUMN updated_at;
ALTER TABLE cuisines DROP COLUMN active;
UPDATE stores SET status = 'inactive' WHERE status = 'draft';
ALTER TABLE stores DROP COLUMN published_at, DROP COLUMN status_note;
ALTER TABLE tenants DROP COLUMN contact_name, DROP COLUMN commission_percent, DROP COLUMN monthly_price, DROP COLUMN notes;

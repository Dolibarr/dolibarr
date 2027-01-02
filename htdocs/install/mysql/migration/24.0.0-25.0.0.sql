
-- Add fields for contract lifecycle management (#34766)
ALTER TABLE llx_contrat ADD COLUMN date_start datetime AFTER date_contrat;
ALTER TABLE llx_contrat ADD COLUMN date_end datetime AFTER date_start;
ALTER TABLE llx_contrat ADD COLUMN frequency_billing varchar(20) AFTER date_end;
ALTER TABLE llx_contrat ADD COLUMN tacit_renewal smallint DEFAULT 0 AFTER frequency_billing;

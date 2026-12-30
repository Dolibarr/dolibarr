--
-- This file is executed by calling /install/index.php page
-- when current version is higher than the name of this file.
-- Be carefull in the position of each SQL request.
--
-- To restrict request to Mysql version x.y minimum use -- VMYSQLx.y
-- To restrict request to Pgsql version x.y minimum use -- VPGSQLx.y
-- To rename a table:       ALTER TABLE llx_table RENAME TO llx_table_new;
--                          Note that "RENAME TO" is both compatible with mysql/postgesql, not the "RENAME" alone.
--                          Also you must complete with renaming the sequence for PGSQL with -- VPGSQL8.2 ALTER SEQUENCE llx_table_rowid_seq RENAME TO llx_table_new_rowid_seq;
-- To add a column:         ALTER TABLE llx_table ADD COLUMN newcol varchar(60) NOT NULL DEFAULT '0' AFTER existingcol;
-- To rename a column:      ALTER TABLE llx_table CHANGE COLUMN oldname newname varchar(60);
-- To drop a column:        ALTER TABLE llx_table DROP COLUMN oldname;
-- To change type of field: ALTER TABLE llx_table MODIFY COLUMN name varchar(60);
-- To drop a foreign key or constraint:   ALTER TABLE llx_table DROP FOREIGN KEY fk_name;
-- To create a unique index:              ALTER TABLE llx_table ADD UNIQUE INDEX uk_table_field (field);
-- To drop an index:        -- VMYSQL4.1 DROP INDEX nomindex ON llx_table;
-- To drop an index:        -- VPGSQL8.2 DROP INDEX nomindex;
-- To make pk to be auto increment (mysql):
-- -- VMYSQL4.3 ALTER TABLE llx_table ADD PRIMARY KEY(rowid);
-- -- VMYSQL4.3 ALTER TABLE llx_table CHANGE COLUMN rowid rowid INTEGER NOT NULL AUTO_INCREMENT;
-- To make pk to be auto increment (postgres):
-- -- VPGSQL8.2 CREATE SEQUENCE llx_table_rowid_seq OWNED BY llx_table.rowid;
-- -- VPGSQL8.2 ALTER TABLE llx_table ADD PRIMARY KEY (rowid);
-- -- VPGSQL8.2 ALTER TABLE llx_table ALTER COLUMN rowid SET DEFAULT nextval('llx_table_rowid_seq');
-- -- VPGSQL8.2 SELECT setval('llx_table_rowid_seq', MAX(rowid)) FROM llx_table;
-- To set a field as NULL:                     -- VMYSQL4.3 ALTER TABLE llx_table MODIFY COLUMN name varchar(60) NULL;
-- To set a field as NULL:                     -- VPGSQL8.2 ALTER TABLE llx_table ALTER COLUMN name DROP NOT NULL;
-- To set a field as NOT NULL:                 -- VMYSQL4.3 ALTER TABLE llx_table MODIFY COLUMN name varchar(60) NOT NULL;
-- To set a field as NOT NULL:                 -- VPGSQL8.2 ALTER TABLE llx_table ALTER COLUMN name SET NOT NULL;
-- To set a field as default NULL:             -- VPGSQL8.2 ALTER TABLE llx_table ALTER COLUMN name SET DEFAULT NULL;
-- Note: fields with type BLOB/TEXT can't have default value.
-- To rebuild sequence for postgresql after insert, by forcing id autoincrement fields:
-- -- VPGSQL8.2 SELECT dol_util_rebuild_sequences();


--noqa:disable=LT09
--noqa:disable=RF03


-- __MEMBER_CIVILITY__ was renamed into __MEMBER_TITLE__ in v21: migrate existing e-mail templates
UPDATE llx_c_email_templates SET topic = REPLACE(topic, '__MEMBER_CIVILITY__', '__MEMBER_TITLE__') WHERE topic LIKE '%MEMBER_CIVILITY%';
UPDATE llx_c_email_templates SET content = REPLACE(content, '__MEMBER_CIVILITY__', '__MEMBER_TITLE__') WHERE content LIKE '%MEMBER_CIVILITY%';

ALTER TABLE llx_product_lot ADD COLUMN entity integer DEFAULT 1;

-- Widget box_members.php removed in v16, but added again by activation of the Members module until v24
DELETE FROM llx_boxes WHERE box_id IN (SELECT rowid FROM llx_boxes_def WHERE file = 'box_members.php');
DELETE FROM llx_boxes_def WHERE file = 'box_members.php';

-- Widget box_last_modified_knowledgerecord.php merged into box_last_knowledgerecord.php in v25
DELETE FROM llx_boxes WHERE box_id IN (SELECT rowid FROM llx_boxes_def WHERE file = 'box_last_modified_knowledgerecord.php');
DELETE FROM llx_boxes_def WHERE file = 'box_last_modified_knowledgerecord.php';

-- Forgotten in previous versions: sequences of renamed tables were not renamed with pgsql
-- VPGSQL8.2 ALTER SEQUENCE IF EXISTS llx_c_methode_commande_fournisseur_rowid_seq RENAME TO llx_c_input_method_rowid_seq;
-- VPGSQL8.2 ALTER SEQUENCE IF EXISTS llx_adherent_options_label_rowid_seq RENAME TO llx_extrafields_rowid_seq;
-- VPGSQL8.2 ALTER SEQUENCE IF EXISTS llx_adherent_options_rowid_seq RENAME TO llx_adherent_extrafields_rowid_seq;
-- VPGSQL8.2 ALTER SEQUENCE IF EXISTS llx_askpricesupplier_extrafields_rowid_seq RENAME TO llx_supplier_proposal_extrafields_rowid_seq;
-- VPGSQL8.2 ALTER SEQUENCE IF EXISTS llx_askpricesupplierdet_extrafields_rowid_seq RENAME TO llx_supplier_proposaldet_extrafields_rowid_seq;
-- VPGSQL8.2 ALTER SEQUENCE IF EXISTS llx_payment_salary_extrafields_rowid_seq RENAME TO llx_salary_extrafields_rowid_seq;
-- VPGSQL8.2 ALTER SEQUENCE IF EXISTS llx_advtargetemailing_rowid_seq RENAME TO llx_mailing_advtarget_rowid_seq;
-- VPGSQL8.2 ALTER SEQUENCE IF EXISTS llx_prelevement_facture_rowid_seq RENAME TO llx_prelevement_rowid_seq;
-- VPGSQL8.2 ALTER SEQUENCE IF EXISTS llx_prelevement_facture_demande_rowid_seq RENAME TO llx_prelevement_demande_rowid_seq;
-- VPGSQL8.2 ALTER SEQUENCE IF EXISTS llx_bank_categ_rowid_seq RENAME TO llx_category_bank_rowid_seq;

-- V13 forgotten: sequences of tables renamed from llx_livraison* to llx_delivery* were not renamed with pgsql

-- VPGSQL8.2 ALTER SEQUENCE IF EXISTS llx_livraison_rowid_seq RENAME TO llx_delivery_rowid_seq;
-- VPGSQL8.2 ALTER SEQUENCE IF EXISTS llx_livraison_extrafields_rowid_seq RENAME TO llx_delivery_extrafields_rowid_seq;
-- VPGSQL8.2 ALTER SEQUENCE IF EXISTS llx_livraisondet_rowid_seq RENAME TO llx_deliverydet_rowid_seq;
-- VPGSQL8.2 ALTER SEQUENCE IF EXISTS llx_livraisondet_extrafields_rowid_seq RENAME TO llx_deliverydet_extrafields_rowid_seq;


-- V24 forgotten

ALTER TABLE llx_blockedlog ADD COLUMN pos_source varchar(32) DEFAULT '';
ALTER TABLE llx_blockedlog ADD COLUMN signature_backward varchar(100) DEFAULT '';
ALTER TABLE llx_blockedlog ADD COLUMN type_code varchar(8) DEFAULT '';
ALTER TABLE llx_blockedlog ADD COLUMN note varchar(128) DEFAULT NULL;

ALTER TABLE llx_reception ADD COLUMN fk_warehouse integer DEFAULT NULL AFTER fk_projet;


-- v25 migration

-- Add the 11 Algerian wilayas created by Law 26-06 and numbered by Decree 26-206.
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (1301, '59', '', 0, '', 'Aflou');
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (1301, '60', '', 0, '', 'Barika');
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (1301, '61', '', 0, '', 'El Kantara');
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (1301, '62', '', 0, '', 'Bir El Ater');
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (1301, '63', '', 0, '', 'El Aricha');
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (1301, '64', '', 0, '', 'Ksar Chellala');
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (1301, '65', '', 0, '', 'Aïn Ouessara');
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (1301, '66', '', 0, '', 'Messaad');
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (1301, '67', '', 0, '', 'Ksar El Boukhari');
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (1301, '68', '', 0, '', 'Bou Saâda');
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (1301, '69', '', 0, '', 'El Abiodh Sidi Cheikh');

-- Add the four Indonesian provinces created in 2022 (UU No. 14, 15, 16 and 29 Tahun 2022) and fix the ncc of Bengkulu.
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (11801, 'PD', '', 0, 'PD', 'Papua Barat Daya');
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (11801, 'PE', '', 0, 'PE', 'Papua Pegunungan');
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (11801, 'PS', '', 0, 'PS', 'Papua Selatan');
INSERT INTO llx_c_departements (fk_region, code_departement, cheflieu, tncc, ncc, nom) VALUES (11801, 'PT', '', 0, 'PT', 'Papua Tengah');
UPDATE llx_c_departements SET ncc = 'BE' WHERE fk_region = 11801 AND code_departement = 'BE' AND ncc = 'BA';

-- Backfill n-n links for existing expense report payments
INSERT INTO llx_paymentexpensereport_expensereport
	(fk_payment, fk_expensereport, amount, multicurrency_code, multicurrency_tx, multicurrency_amount)
SELECT
	pe.rowid AS fk_payment,
	pe.fk_expensereport,
	pe.amount,
	NULL AS multicurrency_code,
	1 AS multicurrency_tx,
	pe.amount AS multicurrency_amount
FROM llx_payment_expensereport AS pe
WHERE pe.fk_expensereport IS NOT NULL
	AND pe.fk_expensereport > 0
	AND NOT EXISTS (
		SELECT 1
		FROM llx_paymentexpensereport_expensereport AS per
		WHERE per.fk_payment = pe.rowid
			AND per.fk_expensereport = pe.fk_expensereport
	);

-- Add per entity payment terms/modes and bank account (issue #39146)
ALTER TABLE llx_societe_perentity ADD COLUMN fk_account integer DEFAULT NULL;
ALTER TABLE llx_societe_perentity ADD COLUMN mode_reglement integer DEFAULT NULL;
ALTER TABLE llx_societe_perentity ADD COLUMN cond_reglement tinyint DEFAULT NULL;
ALTER TABLE llx_societe_perentity ADD COLUMN mode_reglement_supplier tinyint DEFAULT NULL;
ALTER TABLE llx_societe_perentity ADD COLUMN cond_reglement_supplier tinyint DEFAULT NULL;

-- extrafields for links
CREATE TABLE llx_links_extrafields
(
  rowid                     integer AUTO_INCREMENT PRIMARY KEY,
  tms                       timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_object                 integer NOT NULL,
  import_key                varchar(14)                             -- import key
) ENGINE=innodb;
ALTER TABLE llx_links_extrafields ADD UNIQUE INDEX uk_links_extrafields (fk_object);

-- Add user/tms information to element_element
ALTER TABLE llx_element_element ADD COLUMN fk_user_creat integer;
ALTER TABLE llx_element_element ADD COLUMN date_creation datetime;
ALTER TABLE llx_element_element ADD COLUMN fk_user_modif integer;
ALTER TABLE llx_element_element ADD COLUMN tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE llx_c_action_trigger ADD COLUMN enabled varchar(255);

-- Fix #37658 - pu_ttc for supplier invoices now flags a line entered including tax (0 when entered excluding
-- tax). Before this change it was stored unconditionally (pu_ttc = total_ttc / qty), so reset it on existing
-- lines to keep them behaving as excluding tax; it is set again when a line is re-entered including tax.
-- Guarded on MAIN_VERSION_LAST_UPGRADE < major 25 (integer compare, not lexicographic; __DECRYPT handles the
-- encrypted-const case).
-- VMYSQL4.3 UPDATE llx_facture_fourn_det SET pu_ttc = 0 WHERE pu_ttc <> 0 AND EXISTS (SELECT rowid FROM llx_const WHERE __DECRYPT('name')__ = 'MAIN_VERSION_LAST_UPGRADE' AND CAST(SUBSTRING_INDEX(__DECRYPT('value')__, '.', 1) AS UNSIGNED) < 25);
-- VPGSQL8.2 UPDATE llx_facture_fourn_det SET pu_ttc = 0 WHERE pu_ttc <> 0 AND EXISTS (SELECT rowid FROM llx_const WHERE __DECRYPT('name')__ = 'MAIN_VERSION_LAST_UPGRADE' AND CAST(split_part(__DECRYPT('value')__, '.', 1) AS INTEGER) < 25);

-- Explicit contact address mode flag. NULL keeps the legacy resolution for existing records,
-- so an existing alternative contact address stays independent from its thirdparty address.
-- VMYSQL4.1 ALTER TABLE llx_socpeople ADD COLUMN use_thirdparty_address smallint DEFAULT NULL AFTER fk_soc;
-- VPGSQL8.2 ALTER TABLE llx_socpeople ADD COLUMN use_thirdparty_address smallint DEFAULT NULL;

-- Add user information to const
ALTER TABLE llx_const ADD COLUMN fk_user_creat integer;
ALTER TABLE llx_const ADD COLUMN fk_user_modif integer;

-- Switch all azur templates into cyan
UPDATE llx_propal SET model_pdf = 'cyan' WHERE model_pdf = 'azur';
UPDATE llx_const SET value = 'cyan' WHERE value = 'azur' AND name ='PROPALE_ADDON_PDF';
UPDATE llx_document_model SET nom = 'cyan' WHERE nom = 'azur' AND type = 'propal' AND NOT EXISTS (SELECT subquery.nom FROM (SELECT nom, entity FROM llx_document_model WHERE nom = 'cyan' AND type = 'propal') as subquery WHERE subquery.entity = entity);
DELETE FROM llx_document_model WHERE nom = 'azur' AND type = 'propal';

-- Switch all einstein templates into eratosthene
UPDATE llx_commande SET model_pdf = 'eratosthene' WHERE model_pdf = 'einstein';
UPDATE llx_const SET value = 'eratosthene' WHERE value = 'einstein' AND name ='COMMANDE_ADDON_PDF';
UPDATE llx_document_model SET nom = 'eratosthene' WHERE nom = 'einstein' AND type = 'order' AND NOT EXISTS (SELECT subquery.nom FROM (SELECT nom, entity FROM llx_document_model WHERE nom = 'eratosthene' AND type = 'order') as subquery WHERE subquery.entity = entity);
DELETE FROM llx_document_model WHERE nom = 'einstein' AND type = 'order';

-- Switch all aurore templates into zenith
UPDATE llx_supplier_proposal SET model_pdf = 'zenith' WHERE model_pdf = 'aurore';
UPDATE llx_const SET value = 'zenith' WHERE value = 'aurore' AND name ='SUPPLIER_PROPOSAL_ADDON_PDF';
UPDATE llx_document_model SET nom = 'zenith' WHERE nom = 'aurore' AND type = 'supplier_proposal' AND NOT EXISTS (SELECT subquery.nom FROM (SELECT nom, entity FROM llx_document_model WHERE nom = 'zenith' AND type = 'supplier_proposal') as subquery WHERE subquery.entity = entity);
DELETE FROM llx_document_model WHERE nom = 'aurore' AND type = 'supplier_proposal';

-- Switch all muscadet templates into cornas
UPDATE llx_commande_fournisseur SET model_pdf = 'cornas' WHERE model_pdf = 'muscadet';
UPDATE llx_const SET value = 'cornas' WHERE value = 'muscadet' AND name ='COMMANDE_SUPPLIER_ADDON_PDF';
UPDATE llx_document_model SET nom = 'cornas' WHERE nom = 'muscadet' AND type = 'order_supplier' AND NOT EXISTS (SELECT subquery.nom FROM (SELECT nom, entity FROM llx_document_model WHERE nom = 'cornas' AND type = 'order_supplier') as subquery WHERE subquery.entity = entity);
DELETE FROM llx_document_model WHERE nom = 'muscadet' AND type = 'order_supplier';

-- Switch all rouget templates into espadon
UPDATE llx_expedition SET model_pdf = 'espadon' WHERE model_pdf = 'rouget';
UPDATE llx_const SET value = 'espadon' WHERE value = 'rouget' AND name ='EXPEDITION_ADDON_PDF';
UPDATE llx_document_model SET nom = 'espadon' WHERE nom = 'rouget' AND type = 'shipping' AND NOT EXISTS (SELECT subquery.nom FROM (SELECT nom, entity FROM llx_document_model WHERE nom = 'espadon' AND type = 'shipping') as subquery WHERE subquery.entity = entity);
DELETE FROM llx_document_model WHERE nom = 'rouget' AND type = 'shipping';

-- The donation receipt template "generic" (html) has been removed and replaced by the
-- template "standard" (pdf), available for any country. Switch all generic templates into standard.
UPDATE llx_don SET model_pdf = 'pdf_standard_donation' WHERE model_pdf = 'html_generic';
UPDATE llx_const SET value = 'pdf_standard_donation' WHERE value = 'html_generic' AND name ='DON_ADDON_MODEL';
UPDATE llx_document_model SET nom = 'pdf_standard_donation' WHERE nom = 'html_generic' AND type = 'donation' AND NOT EXISTS (SELECT subquery.nom FROM (SELECT nom, entity FROM llx_document_model WHERE nom = 'pdf_standard_donation' AND type = 'donation') as subquery WHERE subquery.entity = entity);
DELETE FROM llx_document_model WHERE nom = 'html_generic' AND type = 'donation';
-- The label of a model is what the user sees in the list of generation templates, so it must
-- show the name of the new template, not the name of the old "generic" one it was migrated from.
UPDATE llx_document_model SET libelle = 'Standard' WHERE nom = 'pdf_standard_donation' AND type = 'donation' AND (libelle IS NULL OR libelle = '' OR libelle = 'generic' OR libelle = 'standard');
-- Same for the "cerfafr" template, so the label shows its display name everywhere.
UPDATE llx_document_model SET libelle = 'Cerfa HTML FR' WHERE nom = 'html_cerfafr' AND type = 'donation' AND (libelle IS NULL OR libelle = '' OR libelle = 'cerfafr');

-- The delivery receipt template "typhon" has been removed and replaced by "storm".
-- Switch all typhon templates into storm.
UPDATE llx_delivery SET model_pdf = 'storm' WHERE model_pdf = 'typhon';
UPDATE llx_const SET value = 'storm' WHERE value = 'typhon' AND name IN ('DELIVERY_ADDON_PDF', 'LIVRAISON_ADDON_PDF');
UPDATE llx_document_model SET nom = 'storm', libelle = NULL WHERE nom = 'typhon' AND type = 'delivery' AND NOT EXISTS (SELECT subquery.nom FROM (SELECT nom, entity FROM llx_document_model WHERE nom = 'storm' AND type = 'delivery') as subquery WHERE subquery.entity = entity);
DELETE FROM llx_document_model WHERE nom = 'typhon' AND type = 'delivery';

-- Index fk_statut on llx_commande for order status filtering (llx_facture already has idx_facture_fk_statut)
ALTER TABLE llx_commande ADD INDEX idx_commande_fk_statut (fk_statut);

-- Indexes on llx_product for the most common product/service list filters
ALTER TABLE llx_product ADD INDEX idx_product_entity_tosell (entity, tosell);
ALTER TABLE llx_product ADD INDEX idx_product_entity_tobuy (entity, tobuy);
ALTER TABLE llx_product ADD INDEX idx_product_datec (datec);
ALTER TABLE llx_product ADD INDEX idx_product_tms (tms);

-- Indexes on email_msgid: the Email Collector and the agenda look an email up by its Message-ID before recording it again
ALTER TABLE llx_actioncomm ADD INDEX idx_actioncomm_email_msgid (email_msgid);
ALTER TABLE llx_ticket ADD INDEX idx_ticket_email_msgid (email_msgid);
ALTER TABLE llx_projet ADD INDEX idx_projet_email_msgid (email_msgid);

-- Optional fine position for rights_def, used by rights filed into another module's
-- section via module_origin (KEY_MODULE) to sort next to a given native right of that module
ALTER TABLE llx_rights_def ADD COLUMN right_position integer DEFAULT 0 NOT NULL AFTER family_position;

-- Add supplier ref on reception lines (standalone receptions)
ALTER TABLE llx_receptiondet_batch ADD COLUMN ref_fourn varchar(128) NULL AFTER cost_price;

-- Rename bookcal availabilities date columns: "end" is a reserved word in
-- PostgreSQL so "CREATE TABLE ... end date ..." never worked there. The
-- PostgreSQL variant must quote "end".
-- VMYSQL ALTER TABLE llx_bookcal_availabilities CHANGE COLUMN start date_start date;
-- VMYSQL ALTER TABLE llx_bookcal_availabilities CHANGE COLUMN end date_end date;
-- VPGSQL ALTER TABLE llx_bookcal_availabilities RENAME COLUMN start TO date_start;
-- VPGSQL ALTER TABLE llx_bookcal_availabilities RENAME COLUMN "end" TO date_end;

-- ExpenseReport: rename date_create into date_creation to align with the Dolibarr naming convention
ALTER TABLE llx_expensereport CHANGE COLUMN date_create date_creation datetime NOT NULL;

-- ElementContact: rename datecreate into date_creation to align with the Dolibarr naming convention
ALTER TABLE llx_element_contact CHANGE COLUMN datecreate date_creation datetime NULL;

-- Mailing: rename date_creat into date_creation to align with the Dolibarr naming convention
ALTER TABLE llx_mailing CHANGE COLUMN date_creat date_creation datetime;
ALTER TABLE llx_mailing_unsubscribe CHANGE COLUMN date_creat date_creation datetime;

-- ECM: rename date_c into date_creation to align with the Dolibarr naming convention
ALTER TABLE llx_ecm_directories CHANGE COLUMN date_c date_creation datetime;
ALTER TABLE llx_ecm_files CHANGE COLUMN date_c date_creation datetime;

-- Multicurrency: rename date_create into date_creation to align with the Dolibarr naming convention
ALTER TABLE llx_multicurrency CHANGE COLUMN date_create date_creation datetime DEFAULT NULL;

-- Holiday: rename date_create into date_creation to align with the Dolibarr naming convention
ALTER TABLE llx_holiday CHANGE COLUMN date_create date_creation datetime NOT NULL;
ALTER TABLE llx_holiday DROP INDEX idx_holiday_date_create;
ALTER TABLE llx_holiday ADD INDEX idx_holiday_date_creation (date_creation);

-- Inventory: add last_main_doc used to save the relative path of last generated main document
ALTER TABLE llx_inventory ADD COLUMN last_main_doc varchar(255) DEFAULT NULL AFTER date_validation;

ALTER TABLE llx_facturedet ADD INDEX idx_facturedet_fk_prev_id (fk_prev_id);
ALTER TABLE llx_facture ADD INDEX idx_facture_situation_cycle_ref (situation_cycle_ref);

-- Lines of a credit note of a situation invoice cycle cancel a progress of the source lines, so their situation_percent must be negative
UPDATE llx_facturedet SET situation_percent = -situation_percent WHERE situation_percent > 0 AND fk_facture IN (SELECT f.rowid FROM llx_facture as f WHERE f.type = 2 AND f.situation_cycle_ref > 0);

-- Reduce response times with high transaction volume
ALTER TABLE llx_facture ADD INDEX idx_facture_status_date (paye, fk_statut, datef);

-- Index on (fk_product, fk_contrat) replaces the redundant index on fk_product alone (it must be created before the drop, as the foreign key fk_contratdet_fk_product needs an index)
ALTER TABLE llx_contratdet ADD INDEX idx_contratdet_fkproduct_fkcontrat (fk_product, fk_contrat);
-- VMYSQL4.1 DROP INDEX idx_contratdet_fk_product ON llx_contratdet;
-- VPGSQL8.2 DROP INDEX idx_contratdet_fk_product;

-- Short-lived tombstone log of deleted agenda events (see llx_deletion_log.sql).
CREATE TABLE llx_deletion_log(
	rowid			integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity			integer NOT NULL DEFAULT 1,
	fk_actioncomm	integer NOT NULL,
	uid				varchar(36) NULL,
	fk_user_action	integer NULL,
	assigned_users	varchar(255) NULL,
	date_deletion	datetime NOT NULL,
	fk_user			integer NULL
) ENGINE=innodb;
ALTER TABLE llx_deletion_log ADD COLUMN uid	varchar(36) NULL;
ALTER TABLE llx_deletion_log ADD COLUMN fk_user_action integer NULL;

ALTER TABLE llx_deletion_log ADD INDEX idx_deletion_log_entity_date (entity, date_deletion);
ALTER TABLE llx_deletion_log ADD INDEX idx_deletion_log_uid (uid);
ALTER TABLE llx_deletion_log ADD INDEX idx_deletion_log_fk_user_action (fk_user_action);
ALTER TABLE llx_deletion_log ADD INDEX idx_deletion_log_date_deletion (date_deletion);

-- Stable unique identifier of an agenda event, kept in llx_deletion_log after the event is deleted.
ALTER TABLE llx_actioncomm ADD COLUMN uid char(36) NULL AFTER ref_ext;
ALTER TABLE llx_actioncomm ADD UNIQUE INDEX uk_actioncomm_uid (uid);


-- Add contract type field (0=customer, 1=supplier)
ALTER TABLE llx_contrat ADD COLUMN fk_contract_type tinyint DEFAULT 0 AFTER ref_ext;

ALTER TABLE llx_commande_fournisseur ADD COLUMN fk_warehouse integer DEFAULT NULL;
-- Table to persist the data an online payment return page needs, server side, instead of relying
-- on the PHP session, which is lost when the browser drops the cookie on the cross site return.
create table llx_onlinepayment_session
(
  rowid             integer AUTO_INCREMENT PRIMARY KEY,
  ext_payment_site  varchar(64) NOT NULL,
  ext_payment_id    varchar(128),
  data              text,
  date_creation     datetime NOT NULL,
  tms               timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  entity            integer DEFAULT 1 NOT NULL
)ENGINE=innodb;

ALTER TABLE llx_onlinepayment_session ADD INDEX idx_onlinepayment_session_ext_payment_id (ext_payment_id);
ALTER TABLE llx_onlinepayment_session ADD INDEX idx_onlinepayment_session_date_creation (date_creation);
ALTER TABLE llx_onlinepayment_session ADD INDEX idx_onlinepayment_session_entity (entity);

-- Human Resources Management(HRM): Add `country_job_id` and `state_job_id` to the `llx_user` table to store the workplace location, enabling vacation filtering by workplace.
ALTER TABLE llx_user ADD COLUMN country_job_id integer DEFAULT NULL;
ALTER TABLE llx_user ADD COLUMN state_job_id integer DEFAULT NULL;

-- SEPA files: category purpose (PmtTpInf/CtgyPurp) and local instrument (PmtTpInf/LclInstrm) per bank account.
-- Allowed codes are the ISO 20022 lists kept as constants of the Account class (Account::SEPA_CATEGORY_PURPOSES, Account::SEPA_LOCAL_INSTRUMENTS).
ALTER TABLE llx_bank_account ADD COLUMN sepa_category_purpose varchar(4) DEFAULT 'CORE' AFTER pti_in_ctti;
ALTER TABLE llx_bank_account ADD COLUMN sepa_local_instrument varchar(4) DEFAULT 'CORE' AFTER sepa_category_purpose;

-- end of migration - nothing after this line

-- Variants: allow standard import/export of variants (attributes, values, combinations,
-- attribute/value links and price levels). The import engine writes import_key
-- unconditionally and resolves an existing record with a SELECT on the update keys.

ALTER TABLE llx_product_attribute ADD COLUMN import_key varchar(14);
ALTER TABLE llx_product_attribute_value ADD COLUMN import_key varchar(14);
ALTER TABLE llx_product_attribute_combination ADD COLUMN import_key varchar(14);
ALTER TABLE llx_product_attribute_combination2val ADD COLUMN import_key varchar(14);
ALTER TABLE llx_product_attribute_combination_price_level ADD COLUMN import_key varchar(14);

-- The columns were nullable, so existing rows may hold NULL and the MODIFY below would then
-- be rejected in strict mode. Normalize before altering, never after.
UPDATE llx_product_attribute_combination SET variation_price = 0 WHERE variation_price IS NULL;
UPDATE llx_product_attribute_combination SET variation_weight = 0 WHERE variation_weight IS NULL;
UPDATE llx_product_attribute_combination_price_level SET variation_price = 0 WHERE variation_price IS NULL;

ALTER TABLE llx_product_attribute_combination MODIFY COLUMN variation_price DOUBLE(24,8) DEFAULT 0 NOT NULL;
ALTER TABLE llx_product_attribute_combination MODIFY COLUMN variation_weight REAL DEFAULT 0 NOT NULL;
ALTER TABLE llx_product_attribute_combination_price_level MODIFY COLUMN variation_price DOUBLE(24,8) DEFAULT 0 NOT NULL;

-- Remove the dangling rows the foreign keys below would reject. These rows are already broken:
-- they reference a parent product, a combination, an attribute or a value that no longer exists.
-- fk_product_child = 0 is excluded: createProductCombination() fills the column after the insert,
-- so 0 is a legitimate transient value and no foreign key is added on that column.
DELETE FROM llx_product_attribute_combination WHERE fk_product_parent NOT IN (SELECT rowid FROM llx_product);
DELETE FROM llx_product_attribute_combination WHERE fk_product_child <> 0 AND fk_product_child NOT IN (SELECT rowid FROM llx_product);
DELETE FROM llx_product_attribute_value WHERE fk_product_attribute NOT IN (SELECT rowid FROM llx_product_attribute);
DELETE FROM llx_product_attribute_combination2val WHERE fk_prod_combination NOT IN (SELECT rowid FROM llx_product_attribute_combination);
DELETE FROM llx_product_attribute_combination2val WHERE fk_prod_attr NOT IN (SELECT rowid FROM llx_product_attribute);
DELETE FROM llx_product_attribute_combination2val WHERE fk_prod_attr_val NOT IN (SELECT rowid FROM llx_product_attribute_value);
DELETE FROM llx_product_attribute_combination_price_level WHERE fk_product_attribute_combination NOT IN (SELECT rowid FROM llx_product_attribute_combination);

-- A combination must not carry twice the same attribute. No unique index ever protected this
-- table, so existing databases may hold duplicated rows: remove them before adding the index.
-- This runs after the cleanup above on purpose: a duplicated couple may hold one broken row and
-- one sane row, and keeping the lowest rowid before the cleanup would destroy the sane one.
-- When both rows are sane and carry different values, the row of lowest rowid is the one kept.
DELETE FROM llx_product_attribute_combination2val WHERE rowid NOT IN (SELECT rowid FROM (SELECT MIN(rowid) as rowid FROM llx_product_attribute_combination2val GROUP BY fk_prod_combination, fk_prod_attr) as tmp);

ALTER TABLE llx_product_attribute_combination2val ADD UNIQUE INDEX uk_product_att_com2v (fk_prod_combination, fk_prod_attr);

ALTER TABLE llx_product_attribute_value ADD CONSTRAINT fk_product_attribute_value_fk_product_attribute FOREIGN KEY (fk_product_attribute) REFERENCES llx_product_attribute (rowid);
ALTER TABLE llx_product_attribute_combination ADD CONSTRAINT fk_product_att_com_product_parent FOREIGN KEY (fk_product_parent) REFERENCES llx_product (rowid);
ALTER TABLE llx_product_attribute_combination2val ADD CONSTRAINT fk_product_att_com2v_prod_combination FOREIGN KEY (fk_prod_combination) REFERENCES llx_product_attribute_combination (rowid);
ALTER TABLE llx_product_attribute_combination2val ADD CONSTRAINT fk_product_att_com2v_prod_attr FOREIGN KEY (fk_prod_attr) REFERENCES llx_product_attribute (rowid);
ALTER TABLE llx_product_attribute_combination2val ADD CONSTRAINT fk_product_att_com2v_prod_attr_val FOREIGN KEY (fk_prod_attr_val) REFERENCES llx_product_attribute_value (rowid);
ALTER TABLE llx_product_attribute_combination_price_level ADD CONSTRAINT fk_prod_att_comb_price_level_combination FOREIGN KEY (fk_product_attribute_combination) REFERENCES llx_product_attribute_combination (rowid);


-- llx_notify_def.entity was never written, every row kept its DEFAULT 1, so filtering the
-- notification queries on it would hide the existing subscriptions. Give each row the entity of the
-- third party or the user it belongs to. Rows tied to neither keep their current value.
-- The MySQL variant is tagged 4.1, not 10.3: the tag is compared with the server version, and MySQL 5.x, 8.x
-- and 9.x are all below 10.3, so with 10.3 only MariaDB ran it.
-- VMYSQL4.1 UPDATE llx_notify_def INNER JOIN llx_societe ON llx_notify_def.fk_soc = llx_societe.rowid SET llx_notify_def.entity = llx_societe.entity WHERE llx_notify_def.fk_soc > 0;
-- VPGSQL9.1 UPDATE llx_notify_def SET entity = llx_societe.entity FROM llx_societe WHERE llx_notify_def.fk_soc = llx_societe.rowid AND llx_notify_def.fk_soc > 0;
-- VMYSQL4.1 UPDATE llx_notify_def INNER JOIN llx_user ON llx_notify_def.fk_user = llx_user.rowid SET llx_notify_def.entity = llx_user.entity WHERE llx_notify_def.fk_user > 0;
-- VPGSQL9.1 UPDATE llx_notify_def SET entity = llx_user.entity FROM llx_user WHERE llx_notify_def.fk_user = llx_user.rowid AND llx_notify_def.fk_user > 0;

-- Payment tables predate the modulebuilder convention of always adding import_key, so unlike
-- most other object tables they never got it. Add it so a future import profile for payments
-- (see htdocs/core/modules/mod*.class.php import_tables_array) is possible.
ALTER TABLE llx_paiement ADD COLUMN import_key varchar(14);
ALTER TABLE llx_paiementfourn ADD COLUMN import_key varchar(14);
ALTER TABLE llx_paiementcharge ADD COLUMN import_key varchar(14);
ALTER TABLE llx_payment_various ADD COLUMN import_key varchar(14);
ALTER TABLE llx_payment_salary ADD COLUMN import_key varchar(14);
ALTER TABLE llx_payment_loan ADD COLUMN import_key varchar(14);

ALTER TABLE llx_loan ADD COLUMN frequency integer DEFAULT 12 NOT NULL;
ALTER TABLE llx_loan ADD COLUMN interest_basis smallint DEFAULT 0 NOT NULL;
ALTER TABLE llx_loan ADD COLUMN balloon_amount double(24,8) DEFAULT 0 NOT NULL;
ALTER TABLE llx_loan ADD COLUMN charge_type smallint DEFAULT 0 NOT NULL;
ALTER TABLE llx_loan ADD COLUMN charge_per_payment smallint DEFAULT 0 NOT NULL;
-- History of the changes of a loan: rate changes, and payments that differ from the schedule,
-- with how the unpaid payments were recalculated.
create table llx_loan_change
(
  rowid				integer AUTO_INCREMENT PRIMARY KEY,
  entity			integer DEFAULT 1 NOT NULL,
  fk_loan			integer NOT NULL,
  datec				datetime,
  tms				timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  date_change		date,							-- date from which the change applies
  reason			varchar(16) NOT NULL,			-- 'rate' (rate change) or 'payment' (payment different from the schedule)
  rate_old			double,
  rate_new			double,
  keep_mode			varchar(16),					-- 'term' (number of payments kept), 'payment' (repayment kept) or '' (no schedule)
  payment_old		double(24,8),
  payment_new		double(24,8),
  nbterm_old		real,
  nbterm_new		real,
  fk_payment_loan	integer DEFAULT NULL,			-- payment that caused the change (reason 'payment')
  fk_user_author	integer DEFAULT NULL
)ENGINE=innodb;
ALTER TABLE llx_loan_change ADD INDEX idx_loan_change_fk_loan (fk_loan);
ALTER TABLE llx_payment_donation ADD COLUMN import_key varchar(14);
ALTER TABLE llx_payment_expensereport ADD COLUMN import_key varchar(14);
ALTER TABLE llx_payment_expensereport ADD COLUMN multicurrency_amount double(24,8) DEFAULT 0 AFTER amount;
UPDATE llx_payment_expensereport SET multicurrency_amount = amount WHERE multicurrency_amount = 0;
ALTER TABLE llx_payment_expensereport ADD COLUMN multicurrency_code varchar(3) AFTER multicurrency_amount;
-- The placeholders __DECRYPT()__ and __ENCRYPT()__, replaced at install time, can not be parsed by sqlfluff.
--noqa:disable=PRS
UPDATE llx_payment_expensereport SET multicurrency_code = (SELECT __DECRYPT('value')__ FROM llx_const WHERE __DECRYPT('name')__ = 'MAIN_MONNAIE' AND entity = (SELECT entity FROM llx_expensereport WHERE rowid = llx_payment_expensereport.fk_expensereport)) WHERE multicurrency_code IS NULL;
--noqa:enable=PRS
ALTER TABLE llx_payment_vat ADD COLUMN import_key varchar(14);

-- llx_paiement_facture (the n-n link between a payment and the invoice(s) it pays) is also
-- needed as an import target, for a "which invoices does this payment apply to" dataset: the
-- generic import engine unconditionally writes import_key on every table of a dataset
-- (modules_import.class.php), including link tables, once they are actually used as a target -
-- unlike llx_element_element/llx_actioncomm_resources, which no current dataset targets.
ALTER TABLE llx_paiement_facture ADD COLUMN import_key varchar(14);

-- AI request log: token usage reported by the provider and the exact model id, for cost reporting in the log viewer
ALTER TABLE llx_ai_request_log ADD COLUMN tokens_input integer;
ALTER TABLE llx_ai_request_log ADD COLUMN tokens_output integer;
ALTER TABLE llx_ai_request_log ADD COLUMN model varchar(255);

-- Link an event attendee to the individual contact represented by the registration.
ALTER TABLE llx_eventorganization_conferenceorboothattendee ADD COLUMN fk_contact integer AFTER fk_soc;
ALTER TABLE llx_eventorganization_conferenceorboothattendee ADD INDEX idx_eventorganization_conferenceorboothattendee_fk_contact (fk_contact);

-- Link an event attendee to the member represented by the registration.
ALTER TABLE llx_eventorganization_conferenceorboothattendee ADD COLUMN fk_member integer AFTER fk_contact;
ALTER TABLE llx_eventorganization_conferenceorboothattendee ADD INDEX idx_eventorganization_conferenceorboothattendee_fk_member (fk_member);


ALTER TABLE llx_actioncomm ADD COLUMN registration_enabled smallint NOT NULL DEFAULT 0 AFTER max_participants;

-- NEW schemas table and schemas extrafields
CREATE TABLE llx_schemas (
    rowid 			integer AUTO_INCREMENT PRIMARY KEY,
    uuid 			varchar(64) NOT NULL,
    name 			varchar(64) NOT NULL,
    label 			varchar(255) NOT NULL,
    schema_kind 	varchar(32) NULL,
    description 	text,
    composed_of 	JSON NULL,
    json_schema 	JSON,
    active 			integer DEFAULT 1 NOT NULL,
    date_creation 	datetime NOT NULL,
    tms 			timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    fk_user_creat 	integer,
    fk_user_modif 	integer,
    entity 			integer DEFAULT 1 NOT NULL
) ENGINE=innodb;

CREATE TABLE llx_extrafields_schemas (
	rowid 			integer AUTO_INCREMENT PRIMARY KEY,
    name 			varchar(64) NOT NULL,
    entity 			integer DEFAULT 1 NOT NULL,
    label 			varchar(255) NOT NULL,
    type 			varchar(64),
    size 			varchar(8) DEFAULT NULL,
    fieldcomputed 	text,
    fielddefault 	text,
    fieldunique 	integer DEFAULT 0,
    fieldrequired 	integer DEFAULT 0,
    perms 			varchar(255),
    enabled 		varchar(255),
    pos 			integer DEFAULT 0,
    alwayseditable 	integer DEFAULT 0,
    emptyonclone 	integer DEFAULT 0,
    param 			text,
    list 			varchar(255) DEFAULT '1',
	printable 		integer DEFAULT 0,
	showintooltip	integer DEFAULT 0,
    totalizable 	boolean default false,
    langs 			varchar(64),
    help 			text,
	aiprompt		text,
    css 			varchar(255),
    cssview 		varchar(255),
    csslist 		varchar(255),
    personal_data	integer DEFAULT 0,
	fk_user_author	integer,
	fk_user_modif	integer,
    fk_schema 		integer NOT NULL,
	datec			datetime,
	tms             timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;

ALTER TABLE llx_schemas ADD UNIQUE INDEX uk_schemas_name (name, entity);
ALTER TABLE llx_schemas ADD INDEX idx_schemas_uuid (uuid);
ALTER TABLE llx_extrafields_schemas ADD UNIQUE INDEX uk_extrafields_schemas_name (fk_schema, name, entity);
ALTER TABLE llx_extrafields_schemas ADD CONSTRAINT fk_extrafields_schemas_fk_schema FOREIGN KEY (fk_schema) REFERENCES llx_schemas (rowid);


-- Barcode management on lots/serial numbers. Columns exist since v15 but were never used.
-- Empty strings must become NULL first: the unique index does not tolerate them like NULL.
UPDATE llx_product_lot SET barcode = NULL WHERE barcode = '';

ALTER TABLE llx_product_lot ADD INDEX idx_product_lot_barcode (barcode);
ALTER TABLE llx_product_lot ADD INDEX idx_product_lot_fk_barcode_type (fk_barcode_type);
ALTER TABLE llx_product_lot ADD UNIQUE INDEX uk_product_lot_barcode (barcode, fk_barcode_type, entity);


-- AI chat: conversation history (reopen past conversations; storage is separate from the pinned context sent to the model)
create table llx_ai_chat_conversation
(
  rowid						integer AUTO_INCREMENT PRIMARY KEY,
  entity					integer DEFAULT 1 NOT NULL,
  fk_user					integer NOT NULL,
  title						varchar(255),
  date_creation				datetime NOT NULL,
  tms						timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)ENGINE=innodb;
create table llx_ai_chat_message
(
  rowid						integer AUTO_INCREMENT PRIMARY KEY,
  fk_conversation			integer NOT NULL,
  role						varchar(16) NOT NULL,
  content_raw				mediumtext,
  content_html				MEDIUMTEXT,
  tool_name					varchar(255),
  pinned					smallint DEFAULT 0,
  is_error					smallint DEFAULT 0,
  position					integer DEFAULT 0,
  datec						datetime NOT NULL
)ENGINE=innodb;
ALTER TABLE llx_ai_chat_conversation ADD INDEX idx_ai_chat_conversation_user (fk_user, tms);
ALTER TABLE llx_ai_chat_message ADD INDEX idx_ai_chat_message_conv (fk_conversation, position);
ALTER TABLE llx_ai_chat_message ADD CONSTRAINT fk_ai_chat_message_conv FOREIGN KEY (fk_conversation) REFERENCES llx_ai_chat_conversation (rowid);

-- Add table for the AI assistant pending write confirmations (MCP multi-round-trip)
create table llx_ai_write_confirmation
(
  rowid						integer AUTO_INCREMENT PRIMARY KEY,
  entity					integer DEFAULT 1 NOT NULL,
  state_hash				varchar(80) NOT NULL,					-- Hash of the requestState handed to the caller
  fk_user					integer NOT NULL,						-- User the state was issued to
  tool_name					varchar(255) NOT NULL,					-- Tool the confirmation is for
  args_hash					varchar(80) NOT NULL,					-- Hash of the arguments, so confirmed arguments cannot change
  preview					text,									-- Description of the pending write
  date_creation				datetime NOT NULL,
  date_expiration			datetime NOT NULL,						-- After this date the state is refused
  date_consumed				datetime,								-- Set when the write was confirmed and executed
  ip						varchar(250)							-- Origin of the request that asked for the write
)ENGINE=innodb;
ALTER TABLE llx_ai_write_confirmation ADD UNIQUE INDEX uk_ai_write_confirmation_state (state_hash, entity);
ALTER TABLE llx_ai_write_confirmation ADD INDEX idx_ai_write_confirmation_expiration (date_expiration);
ALTER TABLE llx_ai_write_confirmation ADD INDEX idx_ai_write_confirmation_fk_user (fk_user);

-- The events of leaves HOLIDAY_VALIDATE, HOLIDAY_MODIFY and HOLIDAY_APPROVE were inserted with the elementtype of the expense reports
-- by the migrations 8.0.0-9.0.0 and 16.0.0-17.0.0 (and the correct rows inserted after were rejected by the unique key on code).
-- Same values as in data/llx_c_action_trigger.sql.
UPDATE llx_c_action_trigger SET elementtype = 'holiday', label = 'Holiday validated', description = 'Executed when a holiday is validated', rang = 802 WHERE code = 'HOLIDAY_VALIDATE' AND elementtype = 'expensereport';
UPDATE llx_c_action_trigger SET elementtype = 'holiday', label = 'Holiday modified', description = 'Executed when a holiday is modified', rang = 801 WHERE code = 'HOLIDAY_MODIFY' AND elementtype = 'expensereport';
UPDATE llx_c_action_trigger SET elementtype = 'holiday', label = 'Holiday approved', description = 'Executed when a holiday is aprouved', rang = 803 WHERE code = 'HOLIDAY_APPROVE' AND elementtype = 'expensereport';

-- The trigger BILL_SUPPLIER_CANCELED is renamed into BILL_SUPPLIER_CANCEL to be consistent with the trigger BILL_CANCEL of customer invoices.
-- Same values as in data/llx_c_action_trigger.sql.
UPDATE llx_c_action_trigger SET code = 'BILL_SUPPLIER_CANCEL' WHERE code = 'BILL_SUPPLIER_CANCELED';

-- On PostgreSQL, repair rowid of llx_c_type_contact that was not set as auto-incremented by migration 20
-- VPGSQL8.2 CREATE SEQUENCE IF NOT EXISTS llx_c_type_contact_rowid_seq OWNED BY llx_c_type_contact.rowid;
-- VPGSQL8.2 ALTER TABLE llx_c_type_contact ALTER COLUMN rowid SET DEFAULT nextval('llx_c_type_contact_rowid_seq');
-- VPGSQL8.2 SELECT setval('llx_c_type_contact_rowid_seq', MAX(rowid)) FROM llx_c_type_contact;

-- Add type of contacts for stock transfer (module is new in v25). Same values as in data/llx_c_type_contact.sql.
INSERT INTO llx_c_type_contact (element, source, code, libelle, active ) VALUES ('stocktransfer', 'internal', 'STRESP', 'Responsible for stock transfers', 1);
INSERT INTO llx_c_type_contact (element, source, code, libelle, active ) VALUES ('stocktransfer', 'external', 'STFROM', 'Contact sending the stock transfer', 1);
INSERT INTO llx_c_type_contact (element, source, code, libelle, active ) VALUES ('stocktransfer', 'external', 'STDEST', 'Contact receiving the stock transfer', 1);

-- Top menu "Banks | Cash" now opens the new bank dashboard page instead of the list of accounts
UPDATE llx_menu SET url = '/compta/bank/index.php?mainmenu=bank&leftmenu=bank' WHERE type = 'top' AND mainmenu = 'bank' AND url LIKE '/compta/bank/list.php?search_status=opened%';

-- Indexes for the widgets of the home page: latest prospects and latest suppliers (sorted on tms) and balance of bank accounts
ALTER TABLE llx_societe ADD INDEX idx_societe_fournisseur_tms(fournisseur, tms);
ALTER TABLE llx_societe ADD INDEX idx_societe_client_tms(client, tms);
ALTER TABLE llx_bank ADD INDEX idx_bank_fk_account_amount(fk_account, amount);

-- The ref of a variant attribute is unique per entity, like the ref of a product, not for the whole database
-- VMYSQL4.1 DROP INDEX uk_product_attribute_ref ON llx_product_attribute;
-- VPGSQL8.2 DROP INDEX uk_product_attribute_ref;
ALTER TABLE llx_product_attribute ADD UNIQUE INDEX uk_product_attribute_ref (ref, entity);

-- Index on the date of modification of thirdparties: the thirdparty area shows the last modified ones
ALTER TABLE llx_societe ADD INDEX idx_societe_tms(tms);

-- API keys created from the user's token tab were written to the deprecated column token, while
-- the API authenticates against tokenstring (where the upgrade that moves user api_key values
-- puts them). Those keys never worked: copy them where they are read.
UPDATE llx_oauth_token SET tokenstring = token WHERE service = 'dolibarr_rest_api' AND tokenstring IS NULL AND token IS NOT NULL;

-- Multicurrency support for contracts. llx_contratdet already had these columns (unused until now);
-- the header table had none, so a contract could never record the currency it was created in.
ALTER TABLE llx_contrat ADD COLUMN fk_multicurrency integer;
ALTER TABLE llx_contrat ADD COLUMN multicurrency_code varchar(3);
ALTER TABLE llx_contrat ADD COLUMN multicurrency_tx double(24,8) DEFAULT 1;
ALTER TABLE llx_contrat ADD COLUMN multicurrency_total_ht double(24,8) DEFAULT 0;
ALTER TABLE llx_contrat ADD COLUMN multicurrency_total_tva double(24,8) DEFAULT 0;
ALTER TABLE llx_contrat ADD COLUMN multicurrency_total_ttc double(24,8) DEFAULT 0;

-- Passkeys (WebAuthn credentials) used by the authentication mode 'passkey', saved into llx_oauth_token with service 'passkey'
ALTER TABLE llx_oauth_token ADD COLUMN passkey_label varchar(255) NULL;
ALTER TABLE llx_oauth_token ADD COLUMN passkey_credential_id varchar(255) NULL;
ALTER TABLE llx_oauth_token ADD COLUMN passkey_user_handle varchar(128) NULL;
ALTER TABLE llx_oauth_token ADD COLUMN passkey_sign_count integer NULL;
ALTER TABLE llx_oauth_token ADD COLUMN passkey_aaguid varchar(36) NULL;
ALTER TABLE llx_oauth_token ADD COLUMN passkey_backup_eligible smallint NULL;
ALTER TABLE llx_oauth_token ADD COLUMN passkey_backup_state smallint NULL;
ALTER TABLE llx_oauth_token ADD UNIQUE INDEX uk_oauth_token_passkey_credential_id (passkey_credential_id);
ALTER TABLE llx_oauth_token ADD INDEX idx_oauth_token_fk_user (fk_user);

-- RF or national reference the supplier provides to accept payments
ALTER TABLE llx_societe_rib ADD COLUMN payment_reference varchar(35) AFTER date_rum;

ALTER TABLE llx_facture_fourn MODIFY COLUMN payment_reference varchar(35);

ALTER TABLE llx_chargesociales MODIFY COLUMN libelle varchar(128) NOT NULL;

ALTER TABLE llx_bank_account ADD COLUMN sepa_transfer_schema_version varchar(2) AFTER sepa_local_instrument;
ALTER TABLE llx_bank_account ADD COLUMN sepa_charge_bearer varchar(4) DEFAULT 'SHAR' AFTER sepa_transfer_schema_version;

ALTER TABLE llx_prelevement_demande ADD COLUMN multicurrency_code varchar(3) AFTER amount;
ALTER TABLE llx_prelevement_demande ADD COLUMN multicurrency_amount double(24,8) AFTER multicurrency_code;

ALTER TABLE llx_prelevement ADD COLUMN fk_expensereport integer NULL AFTER fk_salary;
ALTER TABLE llx_prelevement_demande ADD COLUMN fk_expensereport integer NULL AFTER fk_salary;

-- New page/container types for web sites, they can't be disabled from dictionary (can be included into other pages but not accessed directly)
INSERT INTO llx_c_type_container (code, label, active, module, position, typecontainer, entity) VALUES ('header', 'PageHeader', 1, 'system', 32, 'container', __ENTITY__);
INSERT INTO llx_c_type_container (code, label, active, module, position, typecontainer, entity) VALUES ('footer', 'PageFooter', 1, 'system', 200, 'container', __ENTITY__);

-- Link a various payment to a thirdparty (optional) & add index and contraint
ALTER TABLE llx_payment_various ADD COLUMN fk_soc integer DEFAULT NULL AFTER fk_projet;
ALTER TABLE llx_payment_various ADD INDEX idx_payment_various_datep (datep);
ALTER TABLE llx_payment_various ADD INDEX idx_payment_various_fk_bank (fk_bank);
ALTER TABLE llx_payment_various ADD INDEX idx_payment_various_fk_projet (fk_projet);
ALTER TABLE llx_payment_various ADD INDEX idx_payment_various_fk_soc (fk_soc);
ALTER TABLE llx_payment_various ADD CONSTRAINT fk_payment_various_fk_soc FOREIGN KEY (fk_soc) REFERENCES llx_societe (rowid);

-- Add a primary key on the 4 tables that had none (a primary key is required by Galera and by the other multi-master clusters).
-- llx_category_bankline is a link table of categories, like the llx_categorie_* ones: its primary key is on the existing columns and replaces the unique index.
--noqa:disable=PRS
ALTER TABLE llx_category_bankline ADD PRIMARY KEY pk_category_bankline(lineid, fk_categ);
--noqa:enable=PRS
-- VMYSQL4.1 DROP INDEX uk_category_bankline_lineid ON llx_category_bankline;
-- VPGSQL8.2 DROP INDEX uk_category_bankline_lineid;
-- The 3 other tables get a rowid column as primary key, like the other tables.
-- VMYSQL4.3 ALTER TABLE llx_holiday_users ADD COLUMN rowid integer AUTO_INCREMENT PRIMARY KEY;
-- VPGSQL8.2 ALTER TABLE llx_holiday_users ADD COLUMN rowid SERIAL PRIMARY KEY;
-- VMYSQL4.3 ALTER TABLE llx_user_param ADD COLUMN rowid integer AUTO_INCREMENT PRIMARY KEY;
-- VPGSQL8.2 ALTER TABLE llx_user_param ADD COLUMN rowid SERIAL PRIMARY KEY;
-- VMYSQL4.3 ALTER TABLE llx_opensurvey_user_formanswers ADD COLUMN rowid integer AUTO_INCREMENT PRIMARY KEY;
-- VPGSQL8.2 ALTER TABLE llx_opensurvey_user_formanswers ADD COLUMN rowid SERIAL PRIMARY KEY;

-- Opensurvey: the survey of format 'F' (form): type, position and mandatory flag of a question, and the keys of the 2 tables of the form.
ALTER TABLE llx_opensurvey_formquestions ADD COLUMN type VARCHAR(16) NOT NULL DEFAULT 'radio';
ALTER TABLE llx_opensurvey_formquestions ADD COLUMN position INTEGER NOT NULL DEFAULT 0;
ALTER TABLE llx_opensurvey_formquestions ADD COLUMN mandatory TINYINT NOT NULL DEFAULT 0;
ALTER TABLE llx_opensurvey_formquestions ADD INDEX idx_opensurvey_formquestions_id_sondage (id_sondage);
ALTER TABLE llx_opensurvey_user_formanswers ADD UNIQUE INDEX uk_opensurvey_user_formanswers (fk_user_survey, fk_question);
ALTER TABLE llx_opensurvey_user_formanswers ADD INDEX idx_opensurvey_user_formanswers_fk_question (fk_question);

-- Add the document template of an inventory, so that a generated document can be rebuilt with the same one
ALTER TABLE llx_inventory ADD COLUMN model_pdf varchar(255) AFTER date_validation;

-- Add the document template of a leave request, so that a generated document can be rebuilt with the same one
ALTER TABLE llx_holiday ADD COLUMN model_pdf varchar(255) AFTER import_key;
-- Add the document template of a loan, so that a generated document can be rebuilt with the same one
ALTER TABLE llx_loan ADD COLUMN model_pdf varchar(255) AFTER fk_user_modif;

-- Reference the customer gives to a line of invoice (the line of its purchase order, sent as BT-132 in an e-invoice)
ALTER TABLE llx_facturedet ADD COLUMN ref_customer varchar(128) DEFAULT NULL AFTER ref_ext;
-- Reference the customer gives to a line of order (the line of its purchase order, sent as BT-132 in an e-invoice)
ALTER TABLE llx_commandedet ADD COLUMN ref_customer varchar(128) DEFAULT NULL AFTER ref_ext;

-- TakePOS: store the order printer of an invoice line into a dedicated field instead of special_code
ALTER TABLE llx_facturedet ADD COLUMN pos_printer_id integer NULL AFTER fk_warehouse;
UPDATE llx_facturedet SET pos_printer_id = 1, special_code = 0 WHERE special_code = 4 AND fk_facture IN (SELECT rowid FROM llx_facture WHERE module_source = 'takepos' AND fk_statut = 0);
UPDATE llx_facturedet SET special_code = 0 WHERE special_code IN (1, 2, 3) AND fk_facture IN (SELECT rowid FROM llx_facture WHERE module_source = 'takepos' AND fk_statut = 0);

-- Bank accounts of users: an empty currency is the company currency, and each user has one default bank account per currency
UPDATE llx_user_rib SET currency_code = (SELECT __DECRYPT('value')__ FROM llx_const WHERE __DECRYPT('name')__ = 'MAIN_MONNAIE' AND entity = llx_user_rib.entity) WHERE currency_code IS NULL OR currency_code = '';
UPDATE llx_user_rib SET default_rib = 1 WHERE rowid IN (SELECT rowid FROM (SELECT MIN(rowid) as rowid FROM llx_user_rib GROUP BY fk_user, currency_code HAVING MAX(default_rib) = 0) as tmp);

-- Social and fiscal tax types for Australia
ALTER TABLE llx_c_chargesociales MODIFY COLUMN code varchar(24) NOT NULL;
insert into llx_c_chargesociales (fk_pays, id, libelle, deductible, active, code) values (28, 2801, 'PAYG withholding (PAYGW)',               0, 1, 'TAXAUPAYGW');
insert into llx_c_chargesociales (fk_pays, id, libelle, deductible, active, code) values (28, 2802, 'PAYG income tax instalment (PAYGI)',     0, 1, 'TAXAUPAYGI');
insert into llx_c_chargesociales (fk_pays, id, libelle, deductible, active, code) values (28, 2803, 'Company income tax',                     0, 1, 'TAXAUCIT');
insert into llx_c_chargesociales (fk_pays, id, libelle, deductible, active, code) values (28, 2804, 'Fringe benefits tax (FBT)',              1, 1, 'TAXAUFBT');
insert into llx_c_chargesociales (fk_pays, id, libelle, deductible, active, code) values (28, 2805, 'Superannuation guarantee contributions', 1, 1, 'TAXAUSUPER');
insert into llx_c_chargesociales (fk_pays, id, libelle, deductible, active, code) values (28, 2806, 'Superannuation guarantee charge (SGC)',  1, 1, 'TAXAUSGC');
insert into llx_c_chargesociales (fk_pays, id, libelle, deductible, active, code) values (28, 2807, 'Payroll tax (state or territory)',       1, 1, 'TAXAUPAYROLL');
insert into llx_c_chargesociales (fk_pays, id, libelle, deductible, active, code) values (28, 2808, 'Workers compensation premium',           1, 1, 'TAXAUWORKCOMP');
insert into llx_c_chargesociales (fk_pays, id, libelle, deductible, active, code) values (28, 2809, 'Land tax (state or territory)',          1, 1, 'TAXAULAND');
insert into llx_c_chargesociales (fk_pays, id, libelle, deductible, active, code) values (28, 2810, 'ATO interest charges (GIC / SIC)',       0, 1, 'TAXAUGIC');
insert into llx_c_chargesociales (fk_pays, id, libelle, deductible, active, code) values (28, 2811, 'Activity statement (BAS / IAS)',         0, 1, 'TAXAUBAS');

-- Empty general accounts of thirdparties and users were stored as '-1' (value of the empty option of the select of accounting accounts)
UPDATE llx_societe SET accountancy_code_customer_general = NULL WHERE accountancy_code_customer_general = '-1';
UPDATE llx_societe SET accountancy_code_supplier_general = NULL WHERE accountancy_code_supplier_general = '-1';
UPDATE llx_societe_perentity SET accountancy_code_customer_general = NULL WHERE accountancy_code_customer_general = '-1';
UPDATE llx_societe_perentity SET accountancy_code_supplier_general = NULL WHERE accountancy_code_supplier_general = '-1';
UPDATE llx_user SET accountancy_code_user_general = NULL WHERE accountancy_code_user_general = '-1';

ALTER TABLE llx_website_page MODIFY COLUMN aliasalt text;
ALTER TABLE llx_website_page MODIFY COLUMN htmlheader longtext;
ALTER TABLE llx_website_page MODIFY COLUMN content longtext;

ALTER TABLE llx_ai_chat_message MODIFY COLUMN content_raw mediumtext;

INSERT INTO llx_c_type_resource (code, label, active) VALUES ('RES_MACHINES', 'Machines', 1);

-- Module QuickMemo moved from the id 141916 (range of external modules) to the core id 55020: rename its permission ids 141916xx into 55020xx
UPDATE llx_rights_def SET id = id - 14191600 + 5502000 WHERE id IN (14191611, 14191612, 14191613);
UPDATE llx_user_rights SET fk_id = fk_id - 14191600 + 5502000 WHERE fk_id IN (14191611, 14191612, 14191613);
UPDATE llx_usergroup_rights SET fk_id = fk_id - 14191600 + 5502000 WHERE fk_id IN (14191611, 14191612, 14191613);
DELETE FROM llx_rights_def WHERE id IN (14191611, 14191612, 14191613);

-- Remove duplicate indexes (index on columns that are already the first columns of a unique index)
ALTER TABLE llx_accounting_category_account DROP INDEX idx_accounting_category_account_fk_accounting_category;
ALTER TABLE llx_accounting_transaction_template DROP INDEX idx_accounting_transaction_template_code;
ALTER TABLE llx_asset_model DROP INDEX idx_asset_model_entity;
ALTER TABLE llx_bank DROP INDEX idx_bank_fk_account;
ALTER TABLE llx_bom_bom DROP INDEX idx_bom_bom_ref;
ALTER TABLE llx_c_ziptown DROP INDEX idx_c_ziptown_zip;
ALTER TABLE llx_emailcollector_emailcollectoraction DROP INDEX idx_emailcollector_fk_emailcollector;
ALTER TABLE llx_emailcollector_emailcollectorfilter DROP INDEX idx_emailcollector_fk_emailcollector;
ALTER TABLE llx_eventorganization_conferenceorboothattendee DROP INDEX idx_eventorganization_conferenceorboothattendee_fk_project;
ALTER TABLE llx_paiement_facture DROP INDEX idx_paiement_facture_fk_paiement;
ALTER TABLE llx_paiementfourn_facturefourn DROP INDEX idx_paiementfourn_facturefourn_fk_paiement;
ALTER TABLE llx_product DROP INDEX idx_product_barcode;
ALTER TABLE llx_product_attribute_combination2val DROP INDEX idx_product_att_com2v_prod_combination;
ALTER TABLE llx_product_batch DROP INDEX idx_fk_product_stock;
ALTER TABLE llx_product_fournisseur_price DROP INDEX idx_product_barcode;
ALTER TABLE llx_product_lot DROP INDEX idx_product_lot_barcode;
ALTER TABLE llx_product_perentity DROP INDEX idx_product_perentity_fk_product;
ALTER TABLE llx_product_price_by_qty DROP INDEX idx_product_price_by_qty_fk_product_price;
ALTER TABLE llx_product_stock DROP INDEX idx_product_stock_fk_product;
ALTER TABLE llx_projet DROP INDEX idx_projet_ref;
ALTER TABLE llx_projet_task_dependency DROP INDEX idx_projet_task_dependency_fk_task;
ALTER TABLE llx_societe_perentity DROP INDEX idx_societe_perentity_fk_soc;
ALTER TABLE llx_subscription DROP INDEX idx_subscription_fk_adherent;

-- Remove index of llx_quickmemo_memo_user on fk_memo (duplicate of uk_memo_user). Mysql only: with pgsql, this name is the one of an index of llx_quickmemo_memo
-- VMYSQL4.1 DROP INDEX idx_quickmemo_memo_rowid ON llx_quickmemo_memo_user;

create table llx_categorie_skill
(
  fk_categorie integer NOT NULL,
  fk_skill     integer NOT NULL,
  import_key   varchar(14)
)ENGINE=innodb;

--noqa:disable=PRS
ALTER TABLE llx_categorie_skill ADD PRIMARY KEY pk_categorie_skill (fk_categorie, fk_skill);
--noqa:enable=PRS
ALTER TABLE llx_categorie_skill ADD INDEX idx_categorie_skill_fk_skill (fk_skill);

ALTER TABLE llx_categorie_skill ADD CONSTRAINT fk_categorie_skill_categorie_rowid FOREIGN KEY (fk_categorie) REFERENCES llx_categorie (rowid);
ALTER TABLE llx_categorie_skill ADD CONSTRAINT fk_categorie_skill_fk_skill_rowid FOREIGN KEY (fk_skill) REFERENCES llx_hrm_skill (rowid);

ALTER TABLE llx_accounting_bookkeeping ADD COLUMN doc_date_hour datetime NULL AFTER doc_date;
ALTER TABLE llx_accounting_bookkeeping_tmp ADD COLUMN doc_date_hour datetime NULL AFTER doc_date;
-- Hour of source document is unknown for existing records, so we use doc_date at 12:00:00
-- VMYSQL4.1 UPDATE llx_accounting_bookkeeping SET doc_date_hour = TIMESTAMP(doc_date, '12:00:00') WHERE doc_date_hour IS NULL;
-- VMYSQL4.1 UPDATE llx_accounting_bookkeeping_tmp SET doc_date_hour = TIMESTAMP(doc_date, '12:00:00') WHERE doc_date_hour IS NULL;
-- VPGSQL8.2 UPDATE llx_accounting_bookkeeping SET doc_date_hour = doc_date + time '12:00:00' WHERE doc_date_hour IS NULL;
-- VPGSQL8.2 UPDATE llx_accounting_bookkeeping_tmp SET doc_date_hour = doc_date + time '12:00:00' WHERE doc_date_hour IS NULL;

ALTER TABLE llx_workstation_workstation ADD COLUMN model_pdf varchar(255) AFTER import_key;
ALTER TABLE llx_workstation_workstation ADD COLUMN last_main_doc varchar(255) AFTER model_pdf;

-- Remove the system prompt of the AI assistant saved by previous versions, so the new default prompt of v25 is used
--noqa:disable=PRS
DELETE FROM llx_const WHERE __DECRYPT('name')__ = 'AI_INTENT_PROMPT';
--noqa:enable=PRS

-- Remove MAIN_JS_GRAPH: jflot was removed in v12 and a value other than 'chart' kept from older versions disables all charts (#13773)
--noqa:disable=PRS
DELETE FROM llx_const WHERE __DECRYPT('name')__ = 'MAIN_JS_GRAPH';
--noqa:enable=PRS

-- Rename workflow option to classify supplier proposals as billed when a supplier invoice is validated
--noqa:disable=PRS
UPDATE llx_const SET name = __ENCRYPT('WORKFLOW_SUPPLIER_INVOICE_CLASSIFY_BILLED_SUPPLIER_PROPOSAL')__ WHERE __DECRYPT('name')__ = 'WORKFLOW_ORDER_CLASSIFY_BILLED_SUPPLIER_PROPOSAL';
UPDATE llx_const SET name = __ENCRYPT('WORKFLOW_SUPPLIER_INVOICE_CLASSIFY_BILLED_SUPPLIER_PROPOSAL')__ WHERE __DECRYPT('name')__ = 'WORKFLOW_INVOICE_CLASSIFY_BILLED_SUPPLIER_PROPOSAL';
--noqa:enable=PRS

-- Index on the date of the stock movements: lists and widgets of latest movements are sorted on it
ALTER TABLE llx_stock_mouvement ADD INDEX idx_stock_mouvement_datem (datem);

-- Fix sign of multicurrency amounts of supplier invoice lines. Updating a line of a supplier credit note stored the multicurrency amounts
-- without the sign forced on the other amounts, so the multicurrency totals of the invoice were wrong.
-- Same rule as the fix of lines in repair.sql: the multicurrency amount of a line must have the same sign as the same amount in main currency.
-- Totals of invoices having at least one inconsistent line are recalculated first, like update_price() does (lines with product_type 9
-- excluded), using the fixed sign of lines: inverting the sign of the total like in repair.sql is not enough when only some lines were wrong.
-- Can be replayed: once lines are consistent, no line nor invoice matches anymore.
UPDATE llx_facture_fourn SET
  multicurrency_total_ht = (SELECT SUM(CASE WHEN d.total_ht * d.multicurrency_total_ht < 0 THEN -d.multicurrency_total_ht ELSE d.multicurrency_total_ht END) FROM llx_facture_fourn_det AS d WHERE d.fk_facture_fourn = llx_facture_fourn.rowid AND d.product_type <> 9),
  multicurrency_total_tva = (SELECT SUM(CASE WHEN d.tva * d.multicurrency_total_tva < 0 THEN -d.multicurrency_total_tva ELSE d.multicurrency_total_tva END) FROM llx_facture_fourn_det AS d WHERE d.fk_facture_fourn = llx_facture_fourn.rowid AND d.product_type <> 9),
  multicurrency_total_ttc = (SELECT SUM(CASE WHEN d.total_ttc * d.multicurrency_total_ttc < 0 THEN -d.multicurrency_total_ttc ELSE d.multicurrency_total_ttc END) FROM llx_facture_fourn_det AS d WHERE d.fk_facture_fourn = llx_facture_fourn.rowid AND d.product_type <> 9)
  WHERE rowid IN (SELECT d.fk_facture_fourn FROM llx_facture_fourn_det AS d WHERE d.product_type <> 9 AND (d.total_ht * d.multicurrency_total_ht < 0 OR d.tva * d.multicurrency_total_tva < 0 OR d.total_ttc * d.multicurrency_total_ttc < 0));
UPDATE llx_facture_fourn_det SET multicurrency_subprice = -multicurrency_subprice WHERE pu_ht * multicurrency_subprice < 0;
UPDATE llx_facture_fourn_det SET multicurrency_total_ht = -multicurrency_total_ht WHERE total_ht * multicurrency_total_ht < 0;
UPDATE llx_facture_fourn_det SET multicurrency_total_tva = -multicurrency_total_tva WHERE tva * multicurrency_total_tva < 0;
UPDATE llx_facture_fourn_det SET multicurrency_total_ttc = -multicurrency_total_ttc WHERE total_ttc * multicurrency_total_ttc < 0;

-- Column is boolean on fresh installs but stayed integer on PostgreSQL databases migrated before v19 (broken VPGSQL line in migration 18.0.0-19.0.0), align the type so the boolean field can be written
-- VPGSQL8.2 ALTER TABLE llx_asset_depreciation_options_economic ALTER COLUMN accelerated_depreciation_option DROP DEFAULT, ALTER COLUMN accelerated_depreciation_option TYPE boolean USING accelerated_depreciation_option::integer <> 0, ALTER COLUMN accelerated_depreciation_option SET DEFAULT false;

-- An analytic account code is unique within its axis, not across axes: the same code (e.g. an overhead code) can exist on several axes
ALTER TABLE llx_accounting_analytic_account DROP INDEX uk_accounting_analytic_account;
ALTER TABLE llx_accounting_analytic_account ADD UNIQUE INDEX uk_accounting_analytic_account(fk_axis, code, entity);

-- The French and New Caledonian charts of accounts are named in French, like the other charts named in the language of their country
UPDATE llx_accounting_system SET label = 'Plan comptable général français développé 2025' WHERE pcg_version = 'PCG25-DEV' AND label = 'The developed accountancy french plan 2025';
UPDATE llx_accounting_system SET label = 'Plan comptable français des associations et fondations 2018' WHERE pcg_version = 'PCG18-ASSOC' AND label = 'French foundation chart of accounts 2018';
UPDATE llx_accounting_system SET label = 'Plan comptable général agricole français développé 2014' WHERE pcg_version = 'PCGAFR14-DEV' AND label = 'The developed farm accountancy french plan 2014';
UPDATE llx_accounting_system SET label = 'Plan comptable abrégé de Nouvelle-Calédonie (PCG 1999)' WHERE pcg_version = 'PCG99-ABREGE-NC' AND label = 'The simple accountancy plan for New Caledonia (PCG 1999)';
UPDATE llx_accounting_system SET label = 'Plan comptable de base de Nouvelle-Calédonie (PCG 1999)' WHERE pcg_version = 'PCG99-BASE-NC' AND label = 'The base accountancy plan for New Caledonia (PCG 1999)';

-- v25: only a NULL cost_price falls back to the PMP (a stored 0 is used as is). Convert legacy 0 values to NULL: before v25 the product editor stored 0 when the field was cleared.
UPDATE llx_product SET cost_price = NULL WHERE cost_price = 0;

-- Payments: the ref must be unique per entity (#38627).
UPDATE llx_paiement SET ref = rowid WHERE ref IS NULL OR ref = '';
-- Rename existing duplicates before adding the unique key. The oldest payment keeps its ref, each request adds a suffix on the most recent one still in duplicate.
UPDATE llx_paiement SET ref = CONCAT(ref, 'b') WHERE rowid IN (SELECT maxid FROM (SELECT MAX(rowid) as maxid FROM llx_paiement GROUP BY ref, entity HAVING COUNT(*) > 1) as tmp);
UPDATE llx_paiement SET ref = CONCAT(ref, 'c') WHERE rowid IN (SELECT maxid FROM (SELECT MAX(rowid) as maxid FROM llx_paiement GROUP BY ref, entity HAVING COUNT(*) > 1) as tmp);
UPDATE llx_paiement SET ref = CONCAT(ref, 'd') WHERE rowid IN (SELECT maxid FROM (SELECT MAX(rowid) as maxid FROM llx_paiement GROUP BY ref, entity HAVING COUNT(*) > 1) as tmp);
UPDATE llx_paiement SET ref = CONCAT(ref, 'e') WHERE rowid IN (SELECT maxid FROM (SELECT MAX(rowid) as maxid FROM llx_paiement GROUP BY ref, entity HAVING COUNT(*) > 1) as tmp);
UPDATE llx_paiement SET ref = CONCAT(ref, 'f') WHERE rowid IN (SELECT maxid FROM (SELECT MAX(rowid) as maxid FROM llx_paiement GROUP BY ref, entity HAVING COUNT(*) > 1) as tmp);
UPDATE llx_paiement SET ref = CONCAT(ref, 'g') WHERE rowid IN (SELECT maxid FROM (SELECT MAX(rowid) as maxid FROM llx_paiement GROUP BY ref, entity HAVING COUNT(*) > 1) as tmp);
UPDATE llx_paiement SET ref = CONCAT(ref, 'h') WHERE rowid IN (SELECT maxid FROM (SELECT MAX(rowid) as maxid FROM llx_paiement GROUP BY ref, entity HAVING COUNT(*) > 1) as tmp);
ALTER TABLE llx_paiement ADD UNIQUE INDEX uk_paiement_ref (ref, entity);

-- Each count of a line of inventory (first count, control count, recounts), with who counted and when
CREATE TABLE llx_inventorydet_count
(
	rowid			integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	fk_inventory	integer NOT NULL,
	fk_inventorydet	integer NOT NULL,
	count_number	smallint NOT NULL DEFAULT 1,
	qty				double NOT NULL,
	qty_stock		double DEFAULT NULL,
	status			smallint NOT NULL DEFAULT 0,
	fk_user_count	integer DEFAULT NULL,
	date_count		datetime DEFAULT NULL,
	datec			datetime NOT NULL,
	tms				timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	fk_user_creat	integer NOT NULL,
	fk_user_modif	integer DEFAULT NULL
) ENGINE=innodb;
ALTER TABLE llx_inventorydet_count ADD INDEX idx_inventorydet_count_fk_inventory (fk_inventory);
ALTER TABLE llx_inventorydet_count ADD INDEX idx_inventorydet_count_fk_user_count (fk_user_count);
ALTER TABLE llx_inventorydet_count ADD UNIQUE INDEX uk_inventorydet_count (fk_inventorydet, count_number);
ALTER TABLE llx_inventorydet_count ADD CONSTRAINT fk_inventorydet_count_fk_inventorydet FOREIGN KEY (fk_inventorydet) REFERENCES llx_inventorydet (rowid);

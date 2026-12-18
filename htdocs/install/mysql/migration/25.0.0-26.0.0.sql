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


-- V25 forgotten




-- v26 migration

-- Update intracommreport to DEB/DES declaration object
ALTER TABLE llx_intracommreport MODIFY ref varchar(128) DEFAULT '(PROV)' NOT NULL;
ALTER TABLE llx_intracommreport ADD COLUMN label varchar(255) AFTER entity;
ALTER TABLE llx_intracommreport MODIFY type_declaration varchar(32) DEFAULT 'expedition';
ALTER TABLE llx_intracommreport ADD COLUMN period_month integer AFTER periods;
ALTER TABLE llx_intracommreport ADD COLUMN period_year integer AFTER period_month;
ALTER TABLE llx_intracommreport MODIFY type_export varchar(10) DEFAULT 'deb';
ALTER TABLE llx_intracommreport ADD COLUMN amount double(24,8) AFTER type_export;
ALTER TABLE llx_intracommreport ADD COLUMN description text AFTER content_xml;
ALTER TABLE llx_intracommreport ADD COLUMN note_public text AFTER description;
ALTER TABLE llx_intracommreport ADD COLUMN note_private text AFTER note_public;
ALTER TABLE llx_intracommreport ADD COLUMN fk_user_creat integer AFTER tms;
ALTER TABLE llx_intracommreport ADD COLUMN fk_user_modif integer AFTER fk_user_creat;
ALTER TABLE llx_intracommreport ADD COLUMN last_main_doc varchar(255) AFTER fk_user_modif;
ALTER TABLE llx_intracommreport ADD COLUMN import_key varchar(14) AFTER last_main_doc;
ALTER TABLE llx_intracommreport ADD COLUMN model_pdf varchar(255) AFTER import_key;
ALTER TABLE llx_intracommreport ADD COLUMN status integer DEFAULT 0 NOT NULL AFTER model_pdf;

UPDATE llx_intracommreport SET status = 1 WHERE status = 0 AND content_xml IS NOT NULL AND content_xml <> '';

create table llx_c_intracommreport_mode_transport(
	rowid integer AUTO_INCREMENT PRIMARY KEY,
	code varchar(1),
	label varchar(50),
	active tinyint DEFAULT 1 NOT NULL
) ENGINE=innodb;

INSERT INTO llx_c_intracommreport_mode_transport (rowid, code, label, active) VALUES (1, 1, 'Sea', 1);
INSERT INTO llx_c_intracommreport_mode_transport (rowid, code, label, active) VALUES (2, 2, 'Rail', 1);
INSERT INTO llx_c_intracommreport_mode_transport (rowid, code, label, active) VALUES (3, 3, 'By Road', 1);
INSERT INTO llx_c_intracommreport_mode_transport (rowid, code, label, active) VALUES (4, 4, 'Air', 1);
INSERT INTO llx_c_intracommreport_mode_transport (rowid, code, label, active) VALUES (5, 5, 'Post', 1);
INSERT INTO llx_c_intracommreport_mode_transport (rowid, code, label, active) VALUES (6, 7, 'Fixed transport installations', 1);
INSERT INTO llx_c_intracommreport_mode_transport (rowid, code, label, active) VALUES (7, 8, 'Inland waterways', 1);
INSERT INTO llx_c_intracommreport_mode_transport (rowid, code, label, active) VALUES (8, 9, 'Own propulsion', 1);

INSERT INTO llx_c_type_contact (element, source, code, libelle, active) VALUES ('intracommreport', 'internal', 'INTRACOMMREPORTRESP', 'Responsible for the intracomm report', 1);

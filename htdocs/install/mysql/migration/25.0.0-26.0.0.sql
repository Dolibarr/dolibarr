-- Migrate intracommreport to DEB/DES declaration object (merge of DebWeb module)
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

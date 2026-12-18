-- ===================================================================
-- Copyright (C) 2015       ATM Consulting			<support@atm-consulting.fr>
-- Copyright (C) 2019       Open-DSI				<support@open-dsi.fr>
-- Copyright (C) 2024       Francis Appels			<francis.appels@z-application.com>
-- Copyright (C) 2026       Alexandre Spangaro		<alexandre@inovea-conseil.com>
--
-- This program is free software; you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation; either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program. If not, see <https://www.gnu.org/licenses/>.
--
-- ===================================================================

create table llx_intracommreport
(
  rowid				integer AUTO_INCREMENT PRIMARY KEY,
  ref				varchar(128)       DEFAULT '(PROV)' NOT NULL,	-- report reference number
  entity			integer  DEFAULT 1 NOT NULL,					-- multi company id
  label				varchar(255),									-- label of declaration
  type_declaration	varchar(32)		DEFAULT 'expedition',			-- introduction or expedition
  periods			varchar(32),									-- (deprecated)
  period_month		integer,										-- month of declaration period
  period_year		integer,										-- year of declaration period
  mode				varchar(32),									-- (deprecated)
  type_export		varchar(10)		DEFAULT 'deb',					-- deb or des
  amount			double(24,8),									-- total amount of declaration
  content_xml		text,											-- (deprecated)
  description		text,
  note_public		text,
  note_private		text,
  datec				datetime,
  tms				timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_creat		integer,										-- user id who created
  fk_user_modif		integer,										-- user id who modified
  last_main_doc		varchar(255),									-- last main document
  import_key		varchar(14),
  model_pdf			varchar(255),
  status			integer DEFAULT 0 NOT NULL,						-- 0=draft, 1=validated, 9=canceled
)ENGINE=innodb;

ALTER TABLE llx_intracommreport ADD INDEX idx_intracommreport_ref (ref);
ALTER TABLE llx_intracommreport ADD INDEX idx_intracommreport_status (status);

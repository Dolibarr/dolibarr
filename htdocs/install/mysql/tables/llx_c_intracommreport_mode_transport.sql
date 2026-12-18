-- ========================================================================
-- Copyright (C) 2024       Francis Appels       	<francis.appels@z-application.com>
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

-- ===================================================================
-- Copyright (C) 2024 Laurent Destailleur <eldy@users.sourceforge.net>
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

ALTER TABLE llx_blockedlogcert ADD INDEX idx_blockedlogcert_entity_action (entity,action);
ALTER TABLE llx_blockedlogcert ADD INDEX idx_blockedlogcert_ref_object (ref_object);
-- VMYSQL4.3 ALTER TABLE llx_blockedlogcert ADD INDEX idx_blockedlogcert_linktoref (linktoref(255));
ALTER TABLE llx_blockedlogcert ADD INDEX idx_blockedlogcert_signature (signature);
ALTER TABLE llx_blockedlogcert ADD INDEX idx_blockedlogcert_signature_backward (signature_backward);

-- For debug fields
ALTER TABLE llx_blockedlogcert ADD INDEX idx_blockedlogcert_fk_object_element (fk_object,element);
ALTER TABLE llx_blockedlogcert ADD INDEX idx_blockedlogcert_fk_user (fk_user);

-- We add this index for the "SELECT rowid, signature FROM llx_blockedlogcert FORCE INDEX idx_blockedlogcert_entity_rowid WHERE entity = x AND rowid < z ORDER BY rowid DESC"
ALTER TABLE llx_blockedlogcert ADD INDEX idx_blockedlogcert_entity_rowid (entity, rowid);

--ALTER TABLE llx_blockedlogcert ADD CONSTRAINT fk_blockedlogcert_linktoref FOREIGN KEY (linktoref) REFERENCES llx_blockedlogcert(ref_object);

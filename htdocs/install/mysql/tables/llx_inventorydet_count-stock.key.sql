-- ========================================================================
-- Copyright (C) 2026       Frédéric France  <frederic.france@free.fr>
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
-- ========================================================================

ALTER TABLE llx_inventorydet_count ADD INDEX idx_inventorydet_count_fk_inventory (fk_inventory);
ALTER TABLE llx_inventorydet_count ADD INDEX idx_inventorydet_count_fk_user_count (fk_user_count);

-- One count of each number per line, so two users can not save the same count of a line at the same time
ALTER TABLE llx_inventorydet_count ADD UNIQUE INDEX uk_inventorydet_count (fk_inventorydet, count_number);

ALTER TABLE llx_inventorydet_count ADD CONSTRAINT fk_inventorydet_count_fk_inventorydet FOREIGN KEY (fk_inventorydet) REFERENCES llx_inventorydet (rowid);

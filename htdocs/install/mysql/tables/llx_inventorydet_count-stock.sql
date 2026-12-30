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

-- Each count of a line of inventory: first count, control count, recounts.
-- The quantity retained for the line stays in llx_inventorydet.qty_view.
CREATE TABLE llx_inventorydet_count
(
	rowid			integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	fk_inventory	integer NOT NULL,			-- Inventory of the line, to read or delete all the counts of an inventory without a join
	fk_inventorydet	integer NOT NULL,			-- Line of inventory counted
	count_number	smallint NOT NULL DEFAULT 1,	-- 1 = first count, 2 = control count, 3 and more = recounts
	qty				double NOT NULL,			-- Quantity counted
	qty_stock		double DEFAULT NULL,		-- Stock expected for the line when the count was saved
	status			smallint NOT NULL DEFAULT 0,	-- 0 = count saved, 1 = count retained (its qty is the one put into llx_inventorydet.qty_view)
	fk_user_count	integer DEFAULT NULL,		-- User who counted, may differ from the one who typed the count from a paper sheet
	date_count		datetime DEFAULT NULL,		-- Date of the count
	datec			datetime NOT NULL,
	tms				timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	fk_user_creat	integer NOT NULL,
	fk_user_modif	integer DEFAULT NULL
) ENGINE=innodb;

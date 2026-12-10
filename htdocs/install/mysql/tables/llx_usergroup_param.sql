-- ============================================================================
-- Copyright (C) 2026      Frans Bosman         <21159625+fbosman@users.noreply.github.com>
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
-- ===========================================================================
--
-- Parameters of a user group, same shape as llx_user_param.
-- Used as the group level between a user's own value (llx_user_param)
-- and the global value (llx_const), for example the default home page
-- of the members of a group.
--

create table llx_usergroup_param
(
  rowid         integer      AUTO_INCREMENT PRIMARY KEY,
  fk_usergroup  integer      NOT NULL,
  entity        integer DEFAULT 1 NOT NULL,	-- multi company id
  param         varchar(180)  NOT NULL,
  value         text NOT NULL
)ENGINE=innodb;

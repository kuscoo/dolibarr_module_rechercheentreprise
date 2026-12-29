-- Copyright (C) 2026 Kusco <https://github.com/kuscoo>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.

-- Propositions des actions de masse, et historique de celles qui ont ete appliquees
CREATE TABLE llx_rechercheentreprise_proposal(
	rowid			integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity			integer DEFAULT 1 NOT NULL,
	operation		varchar(16) NOT NULL,
	fk_soc			integer NOT NULL,
	field			varchar(16) NOT NULL,
	old_value		varchar(255) DEFAULT '' NOT NULL,
	new_value		varchar(255) DEFAULT '' NOT NULL,
	info			varchar(255),
	score			smallint,
	status			smallint DEFAULT 0 NOT NULL,
	date_creation	datetime NOT NULL,
	date_apply		datetime,
	fk_user_apply	integer
) ENGINE=innodb;

-- Copyright (C) 2026 Kusco <https://github.com/kuscoo>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.


-- Tables creees avant l'ajout de la correspondance
ALTER TABLE llx_rechercheentreprise_proposal ADD COLUMN score smallint AFTER info;

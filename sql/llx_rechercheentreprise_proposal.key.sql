ALTER TABLE llx_rechercheentreprise_proposal ADD INDEX idx_rechercheentreprise_proposal_operation (entity, operation, status);
ALTER TABLE llx_rechercheentreprise_proposal ADD INDEX idx_rechercheentreprise_proposal_fk_soc (fk_soc);

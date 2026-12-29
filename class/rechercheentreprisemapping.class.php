<?php
/* Copyright (C) 2026 kuscoo <https://github.com/kuscoo>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    rechercheentreprise/class/rechercheentreprisemapping.class.php
 * \ingroup rechercheentreprise
 * \brief   Correspondances entre les données de l'API et les dictionnaires de Dolibarr
 */

/**
 * Correspondances entre les données de l'API et les dictionnaires de Dolibarr.
 *
 * Les dictionnaires sont toujours lus en base, par code et parmi les entrées actives :
 * une entrée renommée reste reconnue, une entrée supprimée ou désactivée n'est jamais utilisée.
 */
class RechercheEntrepriseMapping
{
	/** Valeur enregistrée quand l'administrateur choisit de ne rien remplir */
	const NONE = 'none';

	const PREFIX_WORKFORCE = 'RECHERCHEENTREPRISE_WORKFORCE_';
	const PREFIX_TYPE = 'RECHERCHEENTREPRISE_TYPE_';

	/** Tranche d'effectif Insee => code par défaut dans llx_c_effectif */
	const WORKFORCE = array(
		'00' => self::NONE,
		'01' => 'EF1-5',
		'02' => 'EF1-5',
		'03' => 'EF6-10',
		'11' => 'EF11-50',
		'12' => 'EF11-50',
		'21' => 'EF51-100',
		'22' => 'EF101-500',
		'31' => 'EF101-500',
		'32' => 'EF101-500',
		'41' => 'EF500-',
		'42' => 'EF500-',
		'51' => 'EF500-',
		'52' => 'EF500-',
		'53' => 'EF500-',
	);

	/** Catégorie d'entreprise => code par défaut dans llx_c_typent */
	const TYPE = array(
		'ADMINISTRATION' => 'TE_ADMIN',
		'ASSOCIATION' => self::NONE,
		'GE' => 'TE_GROUP',
		'ETI' => self::NONE,
		'PME' => 'TE_MEDIUM',
		'TPE' => 'TE_SMALL',
	);

	/** @var DoliDB */
	private $db;

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Catégorie utilisée pour choisir le type de tiers (même règle que dans js/rechercheentreprise_form.js)
	 *
	 * @param	array<string,mixed>	$company	Entreprise de l'API
	 * @return	string							Clé de self::TYPE, ou vide
	 */
	public static function category($company)
	{
		$legalform = (string) ($company['nature_juridique'] ?? '');
		$workforce = (string) ($company['tranche_effectif_salarie'] ?? '');
		$category = (string) ($company['categorie_entreprise'] ?? '');
		if (!empty($company['complements']['est_administration']) || preg_match('/^7/', $legalform)) {
			return 'ADMINISTRATION';
		}
		if (!empty($company['complements']['est_association']) || preg_match('/^92/', $legalform)) {
			return 'ASSOCIATION';
		}
		if ($category == 'GE' || $category == 'ETI') {
			return $category;
		}
		if (preg_match('/^0[0-3]$/', $workforce)) {
			return 'TPE';
		}
		return preg_match('/^[1-5]\d$/', $workforce) ? 'PME' : '';
	}

	/**
	 * Code de dictionnaire choisi pour une donnée de l'API
	 *
	 * @param	string	$prefix		self::PREFIX_WORKFORCE ou self::PREFIX_TYPE
	 * @param	string	$key		Clé de self::WORKFORCE ou self::TYPE
	 * @return	string				Code de dictionnaire, ou self::NONE
	 */
	public function getCode($prefix, $key)
	{
		$defaults = ($prefix == self::PREFIX_WORKFORCE ? self::WORKFORCE : self::TYPE);
		return getDolGlobalString($prefix.$key, $defaults[$key]);
	}

	/**
	 * Entrées actives d'un dictionnaire
	 *
	 * @param	string	$table		'c_effectif' ou 'c_typent'
	 * @return	array<string,array{id:int,label:string}>	Entrées par code
	 */
	public function getDictionary($table)
	{
		global $langs, $mysoc;

		$entries = array();
		if (!in_array($table, array('c_effectif', 'c_typent'), true)) {
			return $entries;
		}

		$sql = "SELECT id, code, libelle as label FROM ".$this->db->prefix().$table;
		$sql .= " WHERE active = 1";
		if ($table == 'c_typent') {
			$sql .= " AND (fk_country IS NULL OR fk_country = ".(empty($mysoc->country_id) ? '0' : (int) $mysoc->country_id).")";
		}
		$sql .= " ORDER BY id";
		$resql = $this->db->query($sql);
		if (!$resql) {
			dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);
			return $entries;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			if ($obj->label == '-') {
				continue;
			}
			$label = ($langs->trans($obj->code) != $obj->code ? $langs->trans($obj->code) : $obj->label);
			$entries[$obj->code] = array('id' => (int) $obj->id, 'label' => $label);
		}
		$this->db->free($resql);

		return $entries;
	}

	/**
	 * Correspondance prête à l'emploi : donnée de l'API => id dans le dictionnaire
	 *
	 * @param	string	$prefix		self::PREFIX_WORKFORCE ou self::PREFIX_TYPE
	 * @return	array<string,int>	Seulement les clés dont l'entrée existe et est active (0 si l'entrée a disparu)
	 */
	public function getIds($prefix)
	{
		$isworkforce = ($prefix == self::PREFIX_WORKFORCE);
		$dictionary = $this->getDictionary($isworkforce ? 'c_effectif' : 'c_typent');

		$ids = array();
		foreach (array_keys($isworkforce ? self::WORKFORCE : self::TYPE) as $key) {
			$key = str_pad((string) $key, 2, '0', STR_PAD_LEFT);	// PHP convertit les clés '11' en entiers
			$code = $this->getCode($prefix, $key);
			if ($code != self::NONE) {
				$ids[$key] = isset($dictionary[$code]) ? $dictionary[$code]['id'] : 0;
			}
		}

		return $ids;
	}

	/**
	 * Départements français actifs : code => id
	 *
	 * @return array<string,int>
	 */
	public function getStates()
	{
		$states = array();

		$sql = "SELECT d.rowid, d.code_departement as code";
		$sql .= " FROM ".$this->db->prefix()."c_departements as d, ".$this->db->prefix()."c_regions as r, ".$this->db->prefix()."c_country as c";
		$sql .= " WHERE d.fk_region = r.code_region AND r.fk_pays = c.rowid AND c.code = 'FR'";
		$sql .= " AND d.active = 1 AND r.active = 1";
		$resql = $this->db->query($sql);
		if (!$resql) {
			dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);
			return $states;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$states[$obj->code] = (int) $obj->rowid;
		}
		$this->db->free($resql);

		return $states;
	}
}

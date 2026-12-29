<?php
/* Copyright (C) 2026 Kusco <https://github.com/kuscoo>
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
 * \file    rechercheentreprise/class/rechercheentreprisemassaction.class.php
 * \ingroup rechercheentreprise
 * \brief   Actions de masse sur les tiers : analyse, propositions, application
 */

require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
dol_include_once('/rechercheentreprise/class/rechercheentrepriseapi.class.php');
dol_include_once('/rechercheentreprise/class/rechercheentreprisemapping.class.php');
dol_include_once('/rechercheentreprise/class/rechercheentreprisecase.class.php');

/**
 * Actions de masse sur les tiers.
 *
 * L'analyse ne modifie aucun tiers : elle enregistre des propositions, que l'administrateur choisit d'appliquer.
 */
class RechercheEntrepriseMassAction
{
	const FILL = 'fill';		// Compléter les champs vides
	const NAF = 'naf';			// Passer au code NAF 2025
	const FIND = 'find';		// Retrouver les SIREN/SIRET
	const CLOSED = 'closed';	// Repérer les entreprises fermées
	const DIFF = 'diff';		// Comparer les noms et adresses
	const CHECK = 'check';		// Contrôler les SIREN/SIRET (sans API)
	const LETTERCASE = 'case';	// Harmoniser la casse (sans API)
	const OPERATIONS = array(self::FILL, self::NAF, self::FIND, self::CLOSED, self::DIFF, self::CHECK, self::LETTERCASE);

	/** Actions assez sûres pour proposer « Tout cocher » */
	const CHECK_ALL = array(self::FILL, self::NAF, self::LETTERCASE);

	const STATUS_PENDING = 0;
	const STATUS_APPLIED = 1;
	const STATUS_INFO = 2;		// Simple information : rien à appliquer

	const BATCH = 5;
	const BATCH_LOCAL = 100;	// Actions sans appel de l'API

	/** Tris possibles des propositions */
	const SORTS = array(
		'name' => 's.nom',
		'field' => 'p.field',
		'oldvalue' => 'p.old_value',
		'newvalue' => 'p.new_value',
		'info' => 'p.info',
		'score' => 'p.score',
	);

	/** Tris possibles des tiers indéterminés */
	const UNKNOWN_SORTS = array('unknownname' => 's.nom', 'unknowntown' => 's.zip');

	/** Champ d'une proposition => propriété de Societe */
	const FIELDS = array(
		'siren' => 'idprof1',
		'siret' => 'idprof2',
		'ape' => 'idprof3',
		'rna' => 'idprof6',
		'vat' => 'tva_intra',
		'legalform' => 'forme_juridique_code',
		'workforce' => 'effectif_id',
		'type' => 'typent_id',
		'status' => 'status',
		'name' => 'name',
		'alias' => 'name_alias',
		'address' => 'address',
		'zip' => 'zip',
		'town' => 'town',
		'state' => 'state_id',
	);

	/** Taille des champs texte dans llx_societe */
	const SIZES = array('name' => 128, 'alias' => 128, 'address' => 255, 'zip' => 25, 'town' => 50);

	/** Formes juridiques ignorées pour comparer deux noms */
	const LEGAL_WORDS = 'SA SARL SAS SASU EURL EI EIRL SCI SNC SCP SCM SCOP SCIC SCEA SELARL SELAS GIE GAEC EARL STE SOCIETE ASSOCIATION ASSOC ASSO';

	/** Abréviations d'adresse */
	const ADDRESS_WORDS = array(
		'AV' => 'AVENUE', 'AVE' => 'AVENUE', 'BD' => 'BOULEVARD', 'BLD' => 'BOULEVARD', 'BVD' => 'BOULEVARD', 'PL' => 'PLACE', 'CHE' => 'CHEMIN', 'CH' => 'CHEMIN',
		'RTE' => 'ROUTE', 'IMP' => 'IMPASSE', 'ALL' => 'ALLEE', 'SQ' => 'SQUARE', 'PASS' => 'PASSAGE', 'FG' => 'FAUBOURG', 'FBG' => 'FAUBOURG', 'RES' => 'RESIDENCE',
		'BAT' => 'BATIMENT', 'ST' => 'SAINT', 'STE' => 'SAINTE', 'DR' => 'DOCTEUR', 'GAL' => 'GENERAL', 'GEN' => 'GENERAL', 'MAL' => 'MARECHAL', 'CDT' => 'COMMANDANT',
		'PDT' => 'PRESIDENT', 'PROF' => 'PROFESSEUR', 'B' => 'BIS', 'T' => 'TER',
	);

	/** Taux de correspondance : points de chaque critère, 100 au total */
	const SCORE_NAME = 50;
	const SCORE_ZIP = 15;
	const SCORE_ZIP_AREA = 10;	// Trois premiers chiffres seulement, notamment avec un Cedex
	const SCORE_TOWN = 15;
	const SCORE_ADDRESS = 20;
	const SCORE_STREET = 10;	// Même voie, mais autre numéro
	const SCORE_CLOSE_NAME = 40;	// Nom assez proche pour ne pas chercher plus loin
	const SCORE_MIN_NAME = 25;	// En dessous, le lieu ne compte pas : autre entreprise à la même adresse

	/** @var DoliDB */
	private $db;
	/** @var RechercheEntrepriseApi */
	private $api;
	/** @var RechercheEntrepriseMapping */
	private $mapping;
	/** @var array<string,mixed> */
	private $cache = array();

	/** @var string[] */
	public $errors = array();

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
		$this->api = new RechercheEntrepriseApi();
		$this->mapping = new RechercheEntrepriseMapping($db);
	}

	/**
	 * Requête sur les tiers français concernés
	 *
	 * @param	string	$select		Colonnes
	 * @param	string	$where		Condition supplémentaire
	 * @param	string	$scope		'all', 'customer' ou 'supplier'
	 * @return	string
	 */
	private function sqlThirdparties($select, $where, $scope)
	{
		$sql = "SELECT ".$select." FROM ".$this->db->prefix()."societe as s";
		$sql .= " INNER JOIN ".$this->db->prefix()."c_country as c ON c.rowid = s.fk_pays AND c.code = 'FR'";
		$sql .= " LEFT JOIN ".$this->db->prefix()."c_typent as t ON t.id = s.fk_typent";
		$sql .= " WHERE s.entity IN (".getEntity('societe').") AND s.status = 1 AND (".$where.")";
		if ($scope == 'customer') {
			$sql .= " AND s.client > 0";
		} elseif ($scope == 'supplier') {
			$sql .= " AND s.fournisseur = 1";
		}
		return $sql;
	}

	/**
	 * Condition SQL d'un groupe de tiers sans SIREN ni SIRET.
	 * En cas d'indices contradictoires, 'private' l'emporte.
	 *
	 * @param	string	$group	'private', 'professional' ou 'unknown'
	 * @return	string
	 */
	private function sqlGroup($group)
	{
		$private = "(COALESCE(t.code, '') = 'TE_PRIVATE' OR EXISTS (SELECT a.rowid FROM ".$this->db->prefix()."adherent as a WHERE a.fk_soc = s.rowid AND a.morphy = 'phy'))";
		$professional = "(COALESCE(t.code, 'TE_UNKNOWN') NOT IN ('TE_UNKNOWN', 'TE_OTHER') OR COALESCE(s.fk_forme_juridique, 0) > 0 OR COALESCE(s.tva_intra, '') <> '')";
		$sql = "COALESCE(s.siren, '') = '' AND COALESCE(s.siret, '') = '' AND ";
		if ($group == 'private') {
			return $sql.$private;
		}
		return $sql."NOT ".$private." AND ".($group == 'professional' ? '' : 'NOT ').$professional;
	}

	/**
	 * Condition SQL des tiers à analyser
	 *
	 * @param	string	$operation	Action
	 * @param	int[]	$ids		Tiers indéterminés choisis (action FIND)
	 * @return	string
	 */
	private function sqlOperation($operation, $ids)
	{
		$number = "(COALESCE(s.siren, '') <> '' OR COALESCE(s.siret, '') <> '')";
		switch ($operation) {
			case self::FILL:
				return $number." AND (COALESCE(s.siren, '') = '' OR COALESCE(s.ape, '') = '' OR COALESCE(s.tva_intra, '') = ''"
					." OR COALESCE(s.fk_forme_juridique, 0) = 0 OR COALESCE(s.fk_effectif, 0) = 0 OR COALESCE(s.fk_typent, 0) = 0"
					." OR (COALESCE(s.idprof6, '') = '' AND s.fk_forme_juridique = 92))";
			case self::NAF:
				return $number." AND COALESCE(s.ape, '') <> ''";
			case self::CLOSED:
			case self::DIFF:
			case self::CHECK:
				return $number;
			case self::LETTERCASE:
				return '1 = 1';
			case self::FIND:
				if ($ids) {
					return $this->sqlGroup('unknown')." AND s.rowid IN (".$this->db->sanitize(implode(',', array_map('intval', $ids))).")";
				}
				return $this->sqlGroup('professional');
		}
		return '1 = 0';
	}

	/**
	 * Nombre de tiers d'une requête
	 *
	 * @param	string	$sql	Requête retournant nb
	 * @return	int
	 */
	private function count($sql)
	{
		$resql = $this->db->query($sql);
		$obj = $resql ? $this->db->fetch_object($resql) : null;
		return $obj ? (int) $obj->nb : 0;
	}

	/**
	 * Nombre de tiers à analyser
	 *
	 * @param	string	$operation	Action
	 * @param	string	$scope		Tiers concernés
	 * @param	int[]	$ids		Tiers indéterminés choisis
	 * @return	int
	 */
	public function countToAnalyze($operation, $scope, $ids = array())
	{
		return $this->count($this->sqlThirdparties('COUNT(*) as nb', $this->sqlOperation($operation, $ids), $scope));
	}

	/**
	 * Nombre de tiers sans SIREN ni SIRET dans un groupe
	 *
	 * @param	string	$group	'private', 'professional' ou 'unknown'
	 * @return	int
	 */
	public function countGroup($group)
	{
		return $this->count($this->sqlThirdparties('COUNT(*) as nb', $this->sqlGroup($group), 'all'));
	}

	/**
	 * Tiers indéterminés
	 *
	 * @param	int		$limit		Nombre maximum
	 * @param	int		$offset		Décalage
	 * @param	string	$sortfield	Clé de self::UNKNOWN_SORTS
	 * @param	string	$sortorder	ASC ou DESC
	 * @return	stdClass[]
	 */
	public function fetchUnknown($limit, $offset, $sortfield = '', $sortorder = 'ASC')
	{
		$rows = array();
		$resql = $this->db->query($this->sqlThirdparties('s.rowid, s.nom as name, s.zip, s.town', $this->sqlGroup('unknown'), 'all').$this->db->order((self::UNKNOWN_SORTS[$sortfield] ?? 's.nom').',s.nom,s.rowid', ($sortorder == 'DESC' ? 'DESC' : 'ASC').',ASC,ASC').$this->db->plimit($limit, $offset));
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$rows[] = $obj;
		}
		return $rows;
	}

	/**
	 * Efface les propositions en attente avant une nouvelle analyse. L'historique est conservé.
	 *
	 * @param	string	$operation	Action
	 * @param	int[]	$ids		Seulement pour ces tiers
	 * @return	bool
	 */
	public function clear($operation, $ids = array())
	{
		global $conf;
		$sql = "DELETE FROM ".$this->db->prefix()."rechercheentreprise_proposal WHERE entity = ".((int) $conf->entity);
		$sql .= " AND operation = '".$this->db->escape($operation)."' AND status <> ".self::STATUS_APPLIED;
		if ($ids) {
			$sql .= " AND fk_soc IN (".$this->db->sanitize(implode(',', array_map('intval', $ids))).")";
		}
		return (bool) $this->db->query($sql);
	}

	/**
	 * La table est créée et mise à jour à l'activation du module
	 *
	 * @return	bool
	 */
	public function isTableReady()
	{
		$resql = $this->db->DDLDescTable($this->db->prefix().'rechercheentreprise_proposal', 'score');
		return $resql && $this->db->num_rows($resql) > 0;
	}

	/**
	 * @return	string	Message de la dernière erreur de la base de données
	 */
	public function databaseError()
	{
		global $langs;
		return $langs->transnoentitiesnoconv('RechercheEntrepriseMassDatabaseError', $this->db->lasterror());
	}

	/**
	 * Mémorise la date de la dernière analyse complète, même si elle n'a rien trouvé
	 *
	 * @param	string	$operation	Action
	 * @return	void
	 */
	public function setLastAnalysis($operation)
	{
		global $conf;
		require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
		dolibarr_set_const($this->db, 'RECHERCHEENTREPRISE_MASS_LAST_'.strtoupper($operation), (string) dol_now(), 'chaine', 0, '', $conf->entity);
	}

	/**
	 * @param	string	$operation	Action
	 * @return	int					Date de la dernière analyse complète, 0 si aucune
	 */
	public function getLastAnalysis($operation)
	{
		return getDolGlobalInt('RECHERCHEENTREPRISE_MASS_LAST_'.strtoupper($operation));
	}

	/**
	 * Analyse les tiers suivants
	 *
	 * @param	string	$operation	Action
	 * @param	string	$scope		Tiers concernés
	 * @param	int		$lastid		Dernier tiers déjà analysé
	 * @param	int[]	$ids		Tiers indéterminés choisis
	 * @return	array{lastid:int,processed:int,done:bool,error:string,fatal:bool,retryafter:int}	error : message, fatal : inutile de réessayer
	 */
	public function analyzeBatch($operation, $scope, $lastid, $ids = array())
	{
		global $langs;

		$result = array('lastid' => $lastid, 'processed' => 0, 'done' => false, 'error' => '', 'fatal' => false, 'retryafter' => 0);

		$select = "s.rowid, s.nom as name, s.name_alias, s.address, s.zip, s.town, s.fk_departement, s.siren, s.siret, s.ape, s.tva_intra, s.idprof6, s.fk_forme_juridique, s.fk_effectif, s.fk_typent";
		$sql = $this->sqlThirdparties($select, $this->sqlOperation($operation, $ids), $scope)." AND s.rowid > ".((int) $lastid);
		$batch = in_array($operation, array(self::CHECK, self::LETTERCASE), true) ? self::BATCH_LOCAL : self::BATCH;
		$resql = $this->db->query($sql.$this->db->order('s.rowid', 'ASC').$this->db->plimit($batch));
		if (!$resql) {
			$result['error'] = $this->databaseError();
			$result['fatal'] = true;
			return $result;
		}
		$rows = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$rows[] = $obj;
		}

		foreach ($rows as $row) {
			try {
				if ($operation == self::FIND) {
					$proposals = $this->analyzeByName($row);
				} elseif ($operation == self::CHECK) {
					$proposals = $this->analyzeNumbers($row);
				} elseif ($operation == self::LETTERCASE) {
					$proposals = $this->analyzeCase($row);
				} else {
					$proposals = $this->analyzeByNumber($operation, $row);
				}
			} catch (RechercheEntrepriseApiException $e) {
				// Ce tiers sera repris à l'appel suivant
				dol_syslog(__METHOD__.' '.$e->getMessage(), LOG_WARNING);
				if ($e->getCode() == 429) {
					$result['error'] = $langs->transnoentitiesnoconv('RechercheEntrepriseMassLimited');
				} elseif ($e->getCode()) {
					$result['error'] = $langs->transnoentitiesnoconv('RechercheEntrepriseMassUnavailable', $e->getCode());
				} else {
					$result['error'] = $langs->transnoentitiesnoconv('RechercheEntrepriseMassUnreachable');
				}
				$result['retryafter'] = $e->retryafter;
				return $result;
			}
			foreach ($proposals as $proposal) {
				if (!$this->insert($operation, (int) $row->rowid, $proposal)) {
					$result['error'] = $this->databaseError();
					$result['fatal'] = true;
					return $result;
				}
			}
			$result['lastid'] = (int) $row->rowid;
			$result['processed']++;
		}
		$result['done'] = count($rows) < $batch;

		return $result;
	}

	/**
	 * Simple information, sans rien à appliquer
	 *
	 * @param	string	$key		Clé de traduction
	 * @param	string	$param		Paramètre
	 * @return	array<string,mixed>
	 */
	private function info($key, $param = '')
	{
		global $langs;
		return array('field' => '', 'old' => '', 'new' => '', 'info' => $langs->transnoentitiesnoconv($key, $param), 'status' => self::STATUS_INFO);
	}

	/**
	 * Propositions pour un tiers ayant un SIREN ou un SIRET
	 *
	 * @param	string		$operation	Action
	 * @param	stdClass	$row		Tiers
	 * @return	array<int,array<string,mixed>>
	 * @throws	RechercheEntrepriseApiException
	 */
	private function analyzeByNumber($operation, $row)
	{
		global $langs;

		$siren = preg_replace('/\s/', '', (string) $row->siren);
		$siret = preg_replace('/\s/', '', (string) $row->siret);
		$number = ($siret !== '' ? $siret : $siren);
		if (!preg_match('/^(\d{9}|\d{14})$/', $number) || ($siret !== '' && strlen($siret) != 14)) {
			return array($this->info('RechercheEntrepriseMassInvalidNumber', $number));
		}
		if ($siren !== '' && $siret !== '' && $siren !== substr($siret, 0, 9)) {
			return array($this->info('RechercheEntrepriseMassNumberMismatch', $siren.' / '.$siret));
		}

		$found = $this->api->fetchByNumber($number);
		if (!$found) {
			return array($this->info('RechercheEntrepriseMassNotFound', $number));
		}
		$company = $found['company'];
		$establishment = $found['establishment'];
		$apiname = RechercheEntrepriseApi::text($company['nom_complet'] ?? '');

		if ($operation == self::CLOSED) {
			if (($company['etat_administratif'] ?? 'A') == 'C') {
				$key = 'RechercheEntrepriseMassCompanyClosed';
				$date = $company['date_fermeture'] ?? '';
			} elseif (($establishment['etat_administratif'] ?? 'A') == 'F') {
				$key = 'RechercheEntrepriseMassEstablishmentClosed';
				$date = $establishment['date_fermeture'] ?? '';
			} else {
				return array();
			}
			$date = preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $date) ? dol_print_date(dol_stringtotime(substr($date, 0, 10)), 'day') : '';
			$info = $langs->transnoentitiesnoconv($key).($date ? ' ('.$date.')' : '');
			return array(array('field' => 'status', 'old' => '1', 'new' => '0', 'info' => $info));
		}

		if ($operation == self::DIFF) {
			if (($company['etat_administratif'] ?? 'A') == 'C' || ($establishment['etat_administratif'] ?? 'A') == 'F') {
				return array($this->info('RechercheEntrepriseMassDiffClosed'));
			}
			return $this->analyzeDifferences($row, $company, $establishment);
		}

		// Dolibarr enregistre le code NAF sans point (5 caractères) et l'ajoute à l'affichage
		$naf = self::normalizeNaf(RechercheEntrepriseApi::text($establishment['activite_principale_naf25'] ?? '') ?: RechercheEntrepriseApi::text($company['activite_principale_naf25'] ?? ''));
		if ($operation == self::NAF) {
			$current = trim((string) $row->ape);
			if ($naf === '') {
				return array($this->info('RechercheEntrepriseMassNoNaf', $current));
			}
			if ($current === $naf) {
				return array();
			}
			if (self::normalizeNaf($current) === $naf) {
				// Bon code, mais enregistré avec un point
				return array(array('field' => 'ape', 'old' => (string) $row->ape, 'new' => $naf, 'info' => $langs->transnoentitiesnoconv('RechercheEntrepriseMassNafFormat')));
			}
			$former = RechercheEntrepriseApi::text($establishment['activite_principale'] ?? '') ?: RechercheEntrepriseApi::text($company['activite_principale'] ?? '');
			$info = ($former !== '' && self::normalizeNaf($former) !== self::normalizeNaf($current)) ? $langs->transnoentitiesnoconv('RechercheEntrepriseMassNafDiffers', $former) : '';
			return array(array('field' => 'ape', 'old' => (string) $row->ape, 'new' => $naf, 'info' => $info));
		}

		// Compléter les champs vides
		$values = array(
			'siren' => array($row->siren, substr($number, 0, 9)),
			'ape' => array($row->ape, $naf),
			'vat' => array($row->tva_intra, RechercheEntrepriseApi::text(is_array($company['tva'] ?? null) ? reset($company['tva']) : '')),
			'rna' => array($row->idprof6, RechercheEntrepriseApi::text($company['complements']['identifiant_association'] ?? '')),
			'legalform' => array($row->fk_forme_juridique, $this->legalForm(RechercheEntrepriseApi::text($company['nature_juridique'] ?? ''))),
			'workforce' => array($row->fk_effectif, $this->mappedId(RechercheEntrepriseMapping::PREFIX_WORKFORCE, RechercheEntrepriseApi::text($company['tranche_effectif_salarie'] ?? ''))),
			'type' => array($row->fk_typent, $this->mappedId(RechercheEntrepriseMapping::PREFIX_TYPE, RechercheEntrepriseMapping::category($company))),
		);
		$proposals = array();
		foreach ($values as $field => list($current, $new)) {
			if (self::isEmpty($current) && !self::isEmpty($new)) {
				$proposals[] = array('field' => $field, 'old' => '', 'new' => (string) $new, 'info' => $apiname);
			}
		}
		return $proposals;
	}

	/**
	 * Écarts de nom et d'adresse. Casse, accents, ponctuation, abréviations et forme juridique ne comptent pas.
	 *
	 * @param	stdClass				$row			Tiers
	 * @param	array<string,mixed>		$company		Entreprise de l'API
	 * @param	array<string,mixed>		$establishment	Établissement de l'API
	 * @return	array<int,array<string,mixed>>
	 */
	private function analyzeDifferences($row, $company, $establishment)
	{
		$address = RechercheEntrepriseApi::address($establishment);
		$acronym = RechercheEntrepriseApi::text($company['sigle'] ?? '');
		$casename = getDolGlobalString('RECHERCHEENTREPRISE_CASE_NAME', 'title');
		$caseaddress = getDolGlobalString('RECHERCHEENTREPRISE_CASE_ADDRESS', 'title');
		$proposals = array();

		// Un nom d'usage connu de l'API (sigle, enseigne, nom commercial) n'est pas un écart
		$fullname = RechercheEntrepriseApi::text($company['nom_complet'] ?? '');
		$shortname = RechercheEntrepriseApi::text($company['nom_raison_sociale'] ?? '');
		$known = array_merge(array($fullname, preg_replace('/\s*\(.*\)/', '', $fullname), $shortname, $acronym, $establishment['nom_commercial'] ?? ''), (array) ($establishment['liste_enseignes'] ?? array()));
		$known = array_filter(array_map(function ($name) {
			return self::compareName(RechercheEntrepriseApi::text($name));
		}, $known));
		$name = ($fullname !== '' && dol_strlen($fullname) <= self::SIZES['name']) ? $fullname : ($shortname !== '' ? $shortname : $fullname);
		if ($name !== '' && !in_array(self::compareName((string) $row->name), $known, true)) {
			$proposals[] = array('field' => 'name', 'old' => (string) $row->name, 'new' => RechercheEntrepriseCase::apply($name, $casename, array($acronym)), 'info' => '');
		}

		if ($address['address'] !== '' && !self::isSameAddress((string) $row->address, $address['address'])) {
			$proposals[] = array('field' => 'address', 'old' => (string) $row->address, 'new' => RechercheEntrepriseCase::apply($address['address'], $caseaddress, array($acronym)), 'info' => '');
		}
		// Avec un Cedex, le code postal et la commune géographiques sont aussi corrects
		$zips = array($address['zip'], RechercheEntrepriseApi::text($establishment['code_postal'] ?? ''));
		$zipdiffers = $address['zip'] !== '' && !in_array(preg_replace('/\s/', '', (string) $row->zip), $zips, true);
		if ($zipdiffers) {
			$proposals[] = array('field' => 'zip', 'old' => (string) $row->zip, 'new' => $address['zip'], 'info' => '');
		}
		$towns = array(self::compareTown($address['town']), self::compareTown(RechercheEntrepriseApi::text($establishment['libelle_commune'] ?? '')));
		if ($address['town'] !== '' && !in_array(self::compareTown((string) $row->town), $towns, true)) {
			$proposals[] = array('field' => 'town', 'old' => (string) $row->town, 'new' => RechercheEntrepriseCase::apply($address['town'], $caseaddress, array($acronym)), 'info' => '');
		}
		// Département : seulement s'il contredit l'API, ou si le code postal change
		$state = $this->states()[$address['state']] ?? 0;
		if ($state && $state != (int) $row->fk_departement && ($zipdiffers || !self::isEmpty($row->fk_departement))) {
			$proposals[] = array('field' => 'state', 'old' => self::isEmpty($row->fk_departement) ? '' : (string) $row->fk_departement, 'new' => (string) $state, 'info' => '');
		}

		$official = $fullname.' - '.RechercheEntrepriseApi::text($establishment['adresse'] ?? '');
		foreach ($proposals as &$proposal) {
			$proposal['info'] = $official;
		}
		return $proposals;
	}

	/**
	 * SIREN et SIRET invalides ou incohérents, sans appel de l'API
	 *
	 * @param	stdClass	$row	Tiers
	 * @return	array<int,array<string,mixed>>
	 */
	private function analyzeNumbers($row)
	{
		$siren = preg_replace('/\s/', '', (string) $row->siren);
		$siret = preg_replace('/\s/', '', (string) $row->siret);
		$proposals = array();
		if ($siren !== '' && !self::isValidNumber($siren, 9)) {
			$proposals[] = $this->info('RechercheEntrepriseMassInvalidSiren', $siren);
		}
		if ($siret !== '' && !self::isValidNumber($siret, 14)) {
			$proposals[] = $this->info('RechercheEntrepriseMassInvalidSiret', $siret);
		}
		if ($siren !== '' && $siret !== '' && $siren !== substr($siret, 0, 9)) {
			$proposals[] = $this->info('RechercheEntrepriseMassNumberMismatch', $siren.' / '.$siret);
		}
		return $proposals;
	}

	/**
	 * Champs entièrement en majuscules à convertir, selon la casse choisie dans les paramètres
	 *
	 * @param	stdClass	$row	Tiers
	 * @return	array<int,array<string,mixed>>
	 */
	private function analyzeCase($row)
	{
		$casename = getDolGlobalString('RECHERCHEENTREPRISE_CASE_NAME', 'title');
		$caseaddress = getDolGlobalString('RECHERCHEENTREPRISE_CASE_ADDRESS', 'title');
		$values = array(
			'name' => array($row->name, $casename),
			'alias' => array($row->name_alias, $casename),
			'address' => array($row->address, $caseaddress),
			'town' => array($row->town, $caseaddress),
		);
		$proposals = array();
		foreach ($values as $field => list($current, $mode)) {
			$new = RechercheEntrepriseCase::apply((string) $current, $mode);
			if ($new !== (string) $current) {
				$proposals[] = array('field' => $field, 'old' => (string) $current, 'new' => $new, 'info' => '');
			}
		}
		return $proposals;
	}

	/**
	 * Contrôle de la longueur et de la clé de Luhn. La Poste a sa propre règle pour ses SIRET.
	 *
	 * @param	string	$number		Numéro sans espace
	 * @param	int		$length		9 (SIREN) ou 14 (SIRET)
	 * @return	bool
	 */
	private static function isValidNumber($number, $length)
	{
		if (!preg_match('/^\d{'.((int) $length).'}$/', $number) || (int) $number == 0) {
			return false;
		}
		if ($length == 14 && strpos($number, '356000000') === 0 && array_sum(str_split($number)) % 5 == 0) {
			return true;
		}
		$sum = 0;
		foreach (str_split(strrev($number)) as $i => $digit) {
			$digit = (int) $digit * ($i % 2 ? 2 : 1);
			$sum += $digit > 9 ? $digit - 9 : $digit;
		}
		return $sum % 10 == 0;
	}

	/**
	 * Entreprises possibles pour un tiers sans SIREN ni SIRET, d'après son nom et son code postal
	 *
	 * @param	stdClass	$row	Tiers
	 * @return	array<int,array<string,mixed>>
	 * @throws	RechercheEntrepriseApiException
	 */
	private function analyzeByName($row)
	{
		$name = trim((string) $row->name);
		if (dol_strlen($name) < 3) {
			return array($this->info('RechercheEntrepriseMassNameTooShort'));
		}
		$zip = preg_match('/^\d{5}$/', trim((string) $row->zip)) ? trim((string) $row->zip) : '';
		$proposals = array();
		foreach ($this->searchByName($row, $zip) as $company) {
			list($establishment, $score) = self::bestEstablishment($row, $company);
			$siret = RechercheEntrepriseApi::text($establishment['siret'] ?? '');
			if (!preg_match('/^\d{14}$/', $siret)) {
				continue;
			}
			$apiname = RechercheEntrepriseApi::text($company['nom_complet'] ?? '');
			$info = $apiname.' - '.RechercheEntrepriseApi::text($establishment['adresse'] ?? '');
			$proposals[] = array('field' => 'siret', 'old' => '', 'new' => $siret, 'info' => $info, 'score' => $score);
		}

		usort($proposals, function ($a, $b) {
			return $b['score'] - $a['score'];
		});
		return $proposals ? array_slice($proposals, 0, 3) : array($this->info('RechercheEntrepriseMassNoMatch'));
	}

	/**
	 * @param	mixed	$value	Valeur d'un champ ou identifiant de dictionnaire
	 * @return	bool
	 */
	private static function isEmpty($value)
	{
		return in_array(trim((string) $value), array('', '0', '-1'), true);
	}

	/**
	 * @param	string	$naf	Code NAF, avec ou sans point
	 * @return	string			Code sans point, comme dans la base de Dolibarr
	 */
	private static function normalizeNaf($naf)
	{
		return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $naf));
	}

	/**
	 * @param	string	$name	Nom
	 * @return	string
	 */
	private static function normalizeName($name)
	{
		return trim(preg_replace('/[^A-Z0-9]+/', ' ', strtoupper(dol_string_unaccent($name))));
	}

	/**
	 * @param	string	$name	Nom
	 * @return	string			Forme comparable, sans forme juridique
	 */
	private static function compareName($name)
	{
		$name = self::normalizeName(preg_replace('/\.(?=\w(\.|\b))|(?<=\b\w)\./u', '', $name)); // S.A.R.L.
		$words = array_diff(explode(' ', $name), explode(' ', self::LEGAL_WORDS));
		return $words ? implode(' ', $words) : $name;
	}

	/**
	 * @param	string	$address	Adresse
	 * @return	string				Forme comparable, sans abréviation
	 */
	private static function compareAddress($address)
	{
		$words = explode(' ', self::normalizeName(preg_replace('/(\d)(bis|ter|quater|[a-z])\b/i', '$1 $2', $address)));
		foreach ($words as $i => $word) {
			// B et T ne valent « bis » et « ter » qu'après un numéro
			if (isset(self::ADDRESS_WORDS[$word]) && (strlen($word) > 1 || ($i > 0 && ctype_digit($words[$i - 1])))) {
				$words[$i] = self::ADDRESS_WORDS[$word];
			}
		}
		return implode(' ', $words);
	}

	/**
	 * Un complément en plus ou en moins avant ou après la voie n'est pas un écart
	 *
	 * @param	string	$current	Adresse du tiers
	 * @param	string	$official	Adresse de l'API
	 * @return	bool
	 */
	private static function isSameAddress($current, $official)
	{
		$current = ' '.self::compareAddress($current).' ';
		$official = ' '.self::compareAddress($official).' ';
		// La partie commune doit contenir un numéro et une voie : « 9 RUE X »
		return $current === $official || strpos($current, $official) !== false
			|| (preg_match('/ \d+ (\S+ )*[A-Z]{2,} [A-Z]/', $current) && strpos($official, $current) !== false);
	}

	/**
	 * @param	string	$town	Ville
	 * @return	string			Forme comparable, sans Cedex ni arrondissement
	 */
	private static function compareTown($town)
	{
		return preg_replace(array('/\s*CEDEX.*$/', '/\s+\d+\s*(ER|E|EME)?$/', '/\bSTE\b/', '/\bST\b/'), array('', '', 'SAINTE', 'SAINT'), self::normalizeName($town));
	}

	/**
	 * Départements français actifs : code => identifiant
	 *
	 * @return array<int|string,int>
	 */
	private function states()
	{
		if (!isset($this->cache['states'])) {
			$this->cache['states'] = $this->mapping->getStates();
		}
		return $this->cache['states'];
	}

	/**
	 * Ressemblance de deux noms, quel que soit l'ordre des mots
	 *
	 * @param	string	$name1	Forme comparable
	 * @param	string	$name2	Forme comparable
	 * @return	float			De 0 à 1
	 */
	private static function similarity($name1, $name2)
	{
		$sorted = array();
		foreach (array($name1, $name2) as $name) {
			$words = explode(' ', $name);
			sort($words);
			$sorted[] = implode(' ', $words);
		}
		similar_text($name1, $name2, $percent);
		similar_text($sorted[0], $sorted[1], $sortedpercent);
		return max($percent, $sortedpercent) / 100;
	}

	/**
	 * Points du code postal. Avec un Cedex, le code de l'API et celui de la fiche peuvent différer.
	 *
	 * @param	stdClass				$row			Tiers
	 * @param	array<string,mixed>		$establishment	Établissement de l'API
	 * @return	int
	 */
	private static function zipScore($row, $establishment)
	{
		$zip = preg_replace('/\s/', '', (string) $row->zip);
		$zips = array_filter(array(RechercheEntrepriseApi::text($establishment['cedex'] ?? ''), RechercheEntrepriseApi::text($establishment['code_postal'] ?? '')));
		if ($zip !== '' && in_array($zip, $zips, true)) {
			return self::SCORE_ZIP;
		}
		foreach ($zips as $candidate) {
			if (preg_match('/^\d{5}$/', $zip) && substr($candidate, 0, 3) === substr($zip, 0, 3)) {
				return self::SCORE_ZIP_AREA;
			}
		}
		return 0;
	}

	/**
	 * @param	stdClass				$row			Tiers
	 * @param	array<string,mixed>		$establishment	Établissement de l'API
	 * @return	bool
	 */
	private static function isSameTown($row, $establishment)
	{
		$town = self::compareTown((string) $row->town);
		$towns = array(self::compareTown(RechercheEntrepriseApi::text($establishment['libelle_cedex'] ?? '')), self::compareTown(RechercheEntrepriseApi::text($establishment['libelle_commune'] ?? '')));
		return $town !== '' && in_array($town, $towns, true);
	}

	/**
	 * Établissement ouvert qui correspond le mieux, le siège à égalité
	 *
	 * @param	stdClass				$row		Tiers
	 * @param	array<string,mixed>		$company	Entreprise de l'API
	 * @return	array{0:array<string,mixed>,1:int}	Établissement (vide si aucun) et taux de correspondance
	 */
	private static function bestEstablishment($row, $company)
	{
		$best = array(array(), -1);
		foreach (array_merge(array($company['siege'] ?? array()), $company['matching_etablissements'] ?? array()) as $establishment) {
			if (($establishment['etat_administratif'] ?? '') != 'A') {
				continue;
			}
			$score = self::score($row, $company, $establishment);
			if ($score > $best[1]) {
				$best = array($establishment, $score);
			}
		}
		return $best;
	}

	/**
	 * Nom sans forme juridique : l'API ne trouve pas « SARL Boulangerie Martin »
	 *
	 * @param	string	$name	Nom du tiers
	 * @return	string			Vide s'il ne reste pas assez de texte ou si rien n'est à retirer
	 */
	private static function withoutLegalForm($name)
	{
		$undotted = preg_replace('/\.(?=\w(\.|\b))|(?<=\b\w)\./u', '', $name); // S.A.R.L.
		$short = preg_replace('/(?<![\p{L}\p{N}])('.str_replace(' ', '|', self::LEGAL_WORDS).'|Société)(?![\p{L}\p{N}])/iu', ' ', $undotted);
		$short = trim(preg_replace('/\s+/', ' ', (string) $short), " -,()");
		return ($short !== $name && dol_strlen($short) >= 3) ? $short : '';
	}

	/**
	 * Recherche par nom, élargie tant qu'aucun nom vraiment proche n'est trouvé :
	 * nom et code postal, puis nom sans forme juridique, puis département (code Cedex ou voisin)
	 *
	 * @param	stdClass	$row	Tiers
	 * @param	string		$zip	Code postal, ou vide
	 * @return	array<string,array<string,mixed>>	SIREN => entreprise de l'API
	 * @throws	RechercheEntrepriseApiException
	 */
	private function searchByName($row, $zip)
	{
		$names = array_filter(array(trim((string) $row->name), self::withoutLegalForm(trim((string) $row->name))));
		$params = array('etat_administratif' => 'A', 'per_page' => 3, 'limite_matching_etablissements' => 10);
		$searches = array();
		foreach ($names as $name) {
			$searches[] = array('q' => dol_substr($name, 0, 100)) + $params + ($zip ? array('code_postal' => $zip) : array());
		}
		if ($zip) {
			$department = substr($zip, 0, 2) == '20' ? '2A,2B' : substr($zip, 0, substr($zip, 0, 2) == '97' ? 3 : 2);
			$searches[] = array('q' => dol_substr(end($names), 0, 100), 'departement' => $department, 'per_page' => 10) + $params;
		}

		$found = array();
		foreach ($searches as $search) {
			$close = false;
			foreach ($this->api->search($search) as $company) {
				$establishment = self::bestEstablishment($row, $company)[0];
				// Dans le département : seulement la même ville ou un code postal proche
				if (!$establishment || (isset($search['departement']) && !self::zipScore($row, $establishment) && !self::isSameTown($row, $establishment))) {
					continue;
				}
				$found += array('s'.RechercheEntrepriseApi::text($company['siren'] ?? '') => $company);
				$close = $close || self::nameScore($row, $company, $establishment) >= self::SCORE_CLOSE_NAME;
			}
			if ($close) {
				break;
			}
		}
		return $found;
	}

	/**
	 * Points du nom : le plus ressemblant des noms connus de l'API
	 *
	 * @param	stdClass				$row			Tiers
	 * @param	array<string,mixed>		$company		Entreprise de l'API
	 * @param	array<string,mixed>		$establishment	Établissement de l'API
	 * @return	float
	 */
	private static function nameScore($row, $company, $establishment)
	{
		$fullname = RechercheEntrepriseApi::text($company['nom_complet'] ?? '');
		$names = array_merge(
			array($fullname, preg_replace('/\s*\(.*\)/', '', $fullname), $company['nom_raison_sociale'] ?? '', $company['sigle'] ?? '', $establishment['nom_commercial'] ?? ''),
			(array) ($establishment['liste_enseignes'] ?? array())
		);
		$similarity = 0;
		foreach ($names as $name) {
			$name = self::compareName(RechercheEntrepriseApi::text($name));
			if ($name !== '') {
				$similarity = max($similarity, self::similarity(self::compareName((string) $row->name), $name));
			}
		}
		return self::SCORE_NAME * $similarity;
	}

	/**
	 * Taux de correspondance entre un tiers et un établissement.
	 * Une information absente de la fiche du tiers ne rapporte aucun point : elle ne peut pas être vérifiée.
	 *
	 * @param	stdClass				$row			Tiers
	 * @param	array<string,mixed>		$company		Entreprise de l'API
	 * @param	array<string,mixed>		$establishment	Établissement de l'API
	 * @return	int										De 0 à 100
	 */
	private static function score($row, $company, $establishment)
	{
		$score = self::nameScore($row, $company, $establishment);
		if ($score < self::SCORE_MIN_NAME) {
			return (int) round($score);
		}

		$address = RechercheEntrepriseApi::address($establishment);
		$score += self::zipScore($row, $establishment);
		if (self::isSameTown($row, $establishment)) {
			$score += self::SCORE_TOWN;
		}
		if (trim((string) $row->address) !== '' && $address['address'] !== '') {
			if (self::isSameAddress((string) $row->address, $address['address'])) {
				$score += self::SCORE_ADDRESS;
			} else {
				// Même voie : comparaison sans les numéros
				$streets = array();
				foreach (array((string) $row->address, $address['address']) as $street) {
					$streets[] = trim(preg_replace('/\s*\b\d+( (BIS|TER|QUATER))?\b\s*/', ' ', self::compareAddress($street)));
				}
				if (self::similarity($streets[0], $streets[1]) >= 0.85) {
					$score += self::SCORE_STREET;
				}
			}
		}
		return (int) round($score);
	}

	/**
	 * Formes juridiques françaises actives : code => libellé
	 *
	 * @return array<int|string,string>
	 */
	private function legalForms()
	{
		if (!isset($this->cache['legalforms'])) {
			$this->cache['legalforms'] = array();
			$sql = "SELECT f.code, f.libelle as label FROM ".$this->db->prefix()."c_forme_juridique as f";
			$sql .= " INNER JOIN ".$this->db->prefix()."c_country as c ON c.rowid = f.fk_pays AND c.code = 'FR' WHERE f.active = 1";
			$resql = $this->db->query($sql);
			while ($resql && ($obj = $this->db->fetch_object($resql))) {
				$this->cache['legalforms'][$obj->code] = $obj->label;
			}
		}
		return $this->cache['legalforms'];
	}

	/**
	 * Code du dictionnaire : code Insee complet s'il y a été ajouté, sinon ses deux premiers chiffres
	 *
	 * @param	string	$code	Code Insee à 4 chiffres
	 * @return	string			Vide si absent du dictionnaire
	 */
	private function legalForm($code)
	{
		if (!preg_match('/^\d{4}$/', $code)) {
			return '';
		}
		foreach (array($code, (string) (int) substr($code, 0, 2)) as $candidate) {
			if (isset($this->legalForms()[$candidate])) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * @param	string	$prefix		Constante PREFIX_* de RechercheEntrepriseMapping
	 * @param	string	$key		Tranche d'effectif ou catégorie
	 * @return	int					0 si rien à proposer
	 */
	private function mappedId($prefix, $key)
	{
		if (!isset($this->cache[$prefix])) {
			$this->cache[$prefix] = $this->mapping->getIds($prefix);
		}
		return $this->cache[$prefix][$key] ?? 0;
	}

	/**
	 * Valeur lisible d'une proposition
	 *
	 * @param	string	$field		Champ
	 * @param	string	$value		Valeur enregistrée
	 * @return	string
	 */
	public function label($field, $value)
	{
		global $langs;
		if ($value === '') {
			return '';
		}
		if ($field == 'status') {
			return $langs->transnoentitiesnoconv($value ? 'InActivity' : 'ActivityCeased');
		}
		if ($field == 'legalform') {
			return $this->legalForms()[$value] ?? $value;
		}
		if ($field == 'state') {
			return (string) (array_search((int) $value, $this->states(), true) ?: $value);
		}
		if ($field == 'workforce' || $field == 'type') {
			$table = ($field == 'type' ? 'c_typent' : 'c_effectif');
			if (!isset($this->cache[$table])) {
				$this->cache[$table] = array_column($this->mapping->getDictionary($table), 'label', 'id');
			}
			return $this->cache[$table][$value] ?? $value;
		}
		return $value;
	}

	/**
	 * Enregistre une proposition
	 *
	 * @param	string					$operation	Action
	 * @param	int						$socid		Tiers
	 * @param	array<string,mixed>		$proposal	field, old, new, info, status
	 * @return	bool
	 */
	private function insert($operation, $socid, $proposal)
	{
		global $conf;
		$sql = "INSERT INTO ".$this->db->prefix()."rechercheentreprise_proposal (entity, operation, fk_soc, field, old_value, new_value, info, score, status, date_creation) VALUES (";
		$sql .= ((int) $conf->entity).", '".$this->db->escape($operation)."', ".((int) $socid).", '".$this->db->escape($proposal['field'])."'";
		$sql .= ", '".$this->db->escape($proposal['old'])."', '".$this->db->escape(dol_substr($proposal['new'], 0, self::SIZES[$proposal['field']] ?? 255))."', '".$this->db->escape(dol_substr($proposal['info'], 0, 255))."'";
		$sql .= ", ".(isset($proposal['score']) ? (int) $proposal['score'] : "NULL");
		$sql .= ", ".((int) ($proposal['status'] ?? self::STATUS_PENDING)).", '".$this->db->idate(dol_now())."')";
		if (!$this->db->query($sql)) {
			$this->errors[] = $this->db->lasterror();
			return false;
		}
		return true;
	}

	/**
	 * Propositions enregistrées
	 *
	 * @param	string	$operation	Action
	 * @param	int[]	$status		États voulus
	 * @param	int		$limit		0 = toutes
	 * @param	int		$offset		Décalage
	 * @param	int[]	$ids		Seulement ces propositions
	 * @param	string	$sortfield	Clé de self::SORTS
	 * @param	string	$sortorder	ASC ou DESC
	 * @return	stdClass[]
	 */
	public function fetchProposals($operation, $status, $limit = 0, $offset = 0, $ids = array(), $sortfield = '', $sortorder = 'ASC')
	{
		$rows = array();
		$sql = "SELECT p.rowid, p.fk_soc, p.field, p.old_value, p.new_value, p.info, p.score, p.status, p.date_creation, p.date_apply, s.nom as name, s.zip, s.town, u.login";
		$sql .= $this->sqlProposals($operation, $status);
		if ($ids) {
			$sql .= " AND p.rowid IN (".$this->db->sanitize(implode(',', array_map('intval', $ids))).")";
		}
		// Les signalements restent après les propositions
		$sql .= $this->db->order('p.status,'.(self::SORTS[$sortfield] ?? 's.nom').',s.nom,p.fk_soc,p.rowid', 'ASC,'.($sortorder == 'DESC' ? 'DESC' : 'ASC').',ASC,ASC,ASC');
		if ($limit) {
			$sql .= $this->db->plimit($limit, $offset);
		}
		$resql = $this->db->query($sql);
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$rows[] = $obj;
		}
		return $rows;
	}

	/**
	 * @param	string	$operation	Action
	 * @param	int[]	$status		États voulus
	 * @return	int
	 */
	public function countProposals($operation, $status)
	{
		return $this->count("SELECT COUNT(*) as nb".$this->sqlProposals($operation, $status));
	}

	/**
	 * @param	string	$operation	Action
	 * @param	int[]	$status		États voulus
	 * @return	string
	 */
	private function sqlProposals($operation, $status)
	{
		global $conf;
		$sql = " FROM ".$this->db->prefix()."rechercheentreprise_proposal as p";
		$sql .= " INNER JOIN ".$this->db->prefix()."societe as s ON s.rowid = p.fk_soc AND s.entity IN (".getEntity('societe').")";
		$sql .= " LEFT JOIN ".$this->db->prefix()."user as u ON u.rowid = p.fk_user_apply";
		$sql .= " WHERE p.entity = ".((int) $conf->entity)." AND p.operation = '".$this->db->escape($operation)."'";
		$sql .= " AND p.status IN (".$this->db->sanitize(implode(',', array_map('intval', $status))).")";
		return $sql;
	}

	/**
	 * Applique les propositions choisies
	 *
	 * @param	string	$operation	Action
	 * @param	int[]	$ids		Propositions cochées
	 * @param	User	$user		Utilisateur
	 * @return	int					Nombre de tiers modifiés. Les échecs sont dans $this->errors
	 */
	public function apply($operation, $ids, $user)
	{
		global $langs;

		$bythirdparty = array();
		foreach ($ids ? $this->fetchProposals($operation, array(self::STATUS_PENDING), 0, 0, $ids) : array() as $row) {
			$bythirdparty[$row->fk_soc][] = $row;
		}

		$nb = 0;
		foreach ($bythirdparty as $socid => $rows) {
			$name = $rows[0]->name;
			if ($operation == self::FIND && count($rows) > 1) {
				$this->errors[] = $name.' : '.$langs->transnoentitiesnoconv('RechercheEntrepriseMassOneChoice');
				continue;
			}
			$thirdparty = new Societe($this->db);
			if ($thirdparty->fetch($socid) <= 0) {
				$this->errors[] = $name.' : '.$langs->transnoentitiesnoconv('ErrorRecordNotFound');
				continue;
			}

			$changed = false;
			foreach ($rows as $row) {
				$property = self::FIELDS[$row->field];
				$current = (string) $thirdparty->$property;
				if (self::isEmpty($row->old_value) ? !self::isEmpty($current) : $current !== (string) $row->old_value) {
					$changed = true;
				}
				$thirdparty->$property = $row->new_value;
				if ($row->field == 'siret') {
					$thirdparty->idprof1 = substr($row->new_value, 0, 9);
				}
			}
			if ($changed) {
				$this->errors[] = $name.' : '.$langs->transnoentitiesnoconv('RechercheEntrepriseMassChanged');
				continue;
			}

			$this->db->begin();
			$sql = "UPDATE ".$this->db->prefix()."rechercheentreprise_proposal SET status = ".self::STATUS_APPLIED;
			$sql .= ", date_apply = '".$this->db->idate(dol_now())."', fk_user_apply = ".((int) $user->id);
			$sql .= " WHERE rowid IN (".$this->db->sanitize(implode(',', array_column($rows, 'rowid'))).")";
			$ok = $thirdparty->update($socid, $user) > 0 && $this->db->query($sql);
			if ($ok && $operation == self::FIND) {
				// Les autres entreprises possibles n'ont plus d'intérêt
				$ok = $this->db->query("DELETE FROM ".$this->db->prefix()."rechercheentreprise_proposal WHERE operation = '".self::FIND."' AND status = ".self::STATUS_PENDING." AND fk_soc = ".((int) $socid));
			}
			if ($ok) {
				$this->db->commit();
				$nb++;
			} else {
				$messages = array_map(array($langs, 'transnoentitiesnoconv'), array_filter(array_merge(array($thirdparty->error), $thirdparty->errors)));
				$this->db->rollback();
				$this->errors[] = $name.' : '.implode(', ', array_unique($messages ? $messages : array($langs->transnoentitiesnoconv('Error'))));
			}
		}

		return $nb;
	}

	/**
	 * Donne le type « Particulier » à des tiers indéterminés
	 *
	 * @param	int[]	$ids	Tiers cochés
	 * @param	User	$user	Utilisateur
	 * @return	int				Nombre de tiers modifiés. Les échecs sont dans $this->errors
	 */
	public function markAsPrivate($ids, $user)
	{
		global $langs;

		$dictionary = $this->mapping->getDictionary('c_typent');
		if (empty($dictionary['TE_PRIVATE'])) {
			$this->errors[] = $langs->transnoentitiesnoconv('RechercheEntrepriseMassNoPrivateType');
			return 0;
		}

		$nb = 0;
		$resql = $ids ? $this->db->query($this->sqlThirdparties('s.rowid', $this->sqlOperation(self::FIND, $ids), 'all')) : false;
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$thirdparty = new Societe($this->db);
			if ($thirdparty->fetch($obj->rowid) <= 0) {
				continue;
			}
			$thirdparty->typent_id = $dictionary['TE_PRIVATE']['id'];
			$thirdparty->typent_code = 'TE_PRIVATE';
			if ($thirdparty->update($thirdparty->id, $user) > 0) {
				$nb++;
			} else {
				$messages = array_filter(array_merge(array($thirdparty->error), $thirdparty->errors));
				$this->errors[] = $thirdparty->name.' : '.implode(', ', array_unique(array_map(array($langs, 'transnoentitiesnoconv'), $messages)));
			}
		}
		return $nb;
	}
}

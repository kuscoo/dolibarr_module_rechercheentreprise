<?php
/* Copyright (C) 2023 SuperAdmin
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
 * \file    rechercheentreprise/class/actions_rechercheentreprise.class.php
 * \ingroup rechercheentreprise
 * \brief   Example hook overload.
 *
 * Put detailed description here.
 */

/**
 * Class ActionsRechercheEntreprise
 */
class ActionsRechercheEntreprise
{
	/**
	 * @var DoliDB Database handler.
	 */
	public $db;

	/**
	 * @var string Error code (or message)
	 */
	public $error = '';

	/**
	 * @var array Errors
	 */
	public $errors = array();


	/**
	 * @var array Hook results. Propagated to $hookmanager->resArray for later reuse
	 */
	public $results = array();

	/**
	 * @var string String displayed by executeHook() immediately after return
	 */
	public $resprints;

	/**
	 * @var int		Priority of hook (50 is used if value is not defined)
	 */
	public $priority;

	/**
	 * @var string	Sous-dossier des fichiers JavaScript ('dist/' ou '')
	 */
	public $pathJS;


	/**
	 * Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */

	
	public function __construct($db)
	{
		//pathJS "dist/" or "" (webpack production in "dist/" [js & css])
		$this->pathJS = getDolGlobalString('MAIN_MODULE_RECHERCHEENTREPRISE_PATHJS');
		$this->db = $db;
	}


	/**
	 * Execute action
	 *
	 * @param	array			$parameters		Array of parameters
	 * @param	CommonObject    $object         The object to process (an invoice if you are in invoice module, a propale in propale's module, etc...)
	 * @param	string			$action      	'add', 'update', 'view'
	 * @return	int         					<0 if KO,
	 *                           				=0 if OK but we want to process standard actions too,
	 *                            				>0 if OK and we want to replace standard actions.
	 */
	public function getNomUrl($parameters, &$object, &$action)
	{
		global $db, $langs, $conf, $user;
		$this->resprints = '';
		return 0;
	}


	/**
	 * Ajoute à la fiche tiers la configuration et le script de recherche
	 *
	 * @param	array			$parameters		Array of parameters
	 * @param	CommonObject    $object         Third party
	 * @param	string			$action      	'create', 'edit', 'update'...
	 * @return	int         					0
	 */
	public function formObjectOptions($parameters, &$object, &$action)
	{
		global $langs;

		if ($parameters['currentcontext'] == 'thirdpartycard' && in_array($action, ['create', 'edit', 'update'], true)) {
			dol_include_once('/rechercheentreprise/class/rechercheentreprisemapping.class.php');
			$langs->load('rechercheentreprise@rechercheentreprise');
			$mapping = new RechercheEntrepriseMapping($this->db);

			$labels = array();
			foreach (array('search', 'vatTitle', 'vatNeedsSiren', 'confirmReplace', 'legalFormMissing', 'workforceMissing', 'typeMissing', 'checkCountry', 'checkKept') as $key) {
				$labels[$key] = str_replace('\n', "\n", $langs->transnoentitiesnoconv('RechercheEntrepriseForm'.ucfirst($key), '%s', '%s', '%s', '%s'));
			}
			$formdata = array(
				'labels' => $labels,
				'states' => (object) $mapping->getStates(),
				'workforce' => (object) $mapping->getIds(RechercheEntrepriseMapping::PREFIX_WORKFORCE),
				'type' => (object) $mapping->getIds(RechercheEntrepriseMapping::PREFIX_TYPE),
			);

			print '<fieldset id="fetch_annuaires_conf" hidden>';
			foreach (array('ANNUAIRE_ID', 'NB_BY_PAGE', 'NB_ETABLISSEMENT', 'ACTIF_ONLY', 'RADIUS') as $name) {
				print '<input id="RECHERCHEENTREPRISE_'.$name.'" value="'.dol_escape_htmltag(getDolGlobalString('RECHERCHEENTREPRISE_'.$name)).'">';
			}
			foreach (array('CASE_NAME', 'CASE_ADDRESS') as $name) {
				print '<input id="RECHERCHEENTREPRISE_'.$name.'" value="'.dol_escape_htmltag(getDolGlobalString('RECHERCHEENTREPRISE_'.$name, 'title')).'">';
			}
			print '<input id="RECHERCHEENTREPRISE_FORM_DATA" value="'.htmlspecialchars(json_encode($formdata), ENT_QUOTES, 'UTF-8').'">';
			print '<script type="module" src="../custom/rechercheentreprise/js/'.$this->pathJS.'doli_annuaires.js"></script>';
			print '</fieldset>';
		}
		return 0;
	}
}

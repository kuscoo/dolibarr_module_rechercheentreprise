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
	 * Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */

	
	public function __construct($db)
	{
		global $conf;
		//pathJS "dist/" or "" (webpack production in "dist/" [js & css])
		$this->pathJS = $conf->global->MAIN_MODULE_RECHERCHEENTREPRISE_PATHJS;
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


	public function formObjectOptions($parameters, &$object, &$action)
	{
		global $conf;

		if ( $parameters['currentcontext'] == 'thirdpartycard' && in_array($action, ['create', 'edit', 'update'], true)) {
		
			print '<fieldset id="fetch_annuaires_conf" hidden>';
			print '<input id="RECHERCHEENTREPRISE_ANNUAIRE_ID" value="'. $conf->global->RECHERCHEENTREPRISE_ANNUAIRE_ID.'">' ;
			print '<input id="RECHERCHEENTREPRISE_NB_BY_PAGE" value="'. $conf->global->RECHERCHEENTREPRISE_NB_BY_PAGE.'">' ;
			print '<input id="RECHERCHEENTREPRISE_NB_ETABLISSEMENT" value="'. $conf->global->RECHERCHEENTREPRISE_NB_ETABLISSEMENT.'">' ;
			print '<input id="RECHERCHEENTREPRISE_ACTIF_ONLY" value="'. $conf->global->RECHERCHEENTREPRISE_ACTIF_ONLY.'">';
			print '<input id="RECHERCHEENTREPRISE_RADIUS" value="'. $conf->global->RECHERCHEENTREPRISE_RADIUS.'">';
			print '<script type="module" src="../custom/rechercheentreprise/js/' . $this->pathJS . 'doli_annuaires.js"></script>';
			print '</fieldset>';
		}
		return 0;
	}
}

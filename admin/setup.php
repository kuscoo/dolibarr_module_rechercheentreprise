<?php
/* Copyright (C) 2004-2017 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2023 SuperAdmin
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
 * \file    rechercheentreprise/admin/setup.php
 * \ingroup rechercheentreprise
 * \brief   RechercheEntreprise setup page.
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME']; $tmp2 = realpath(__FILE__); $i = strlen($tmp) - 1; $j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--; $j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
// Try main.inc.php using relative path
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

global $langs, $user;

// Libraries
require_once DOL_DOCUMENT_ROOT."/core/lib/admin.lib.php";
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formsetup.class.php';
require_once '../lib/rechercheentreprise.lib.php';
require_once '../class/rechercheentreprisemapping.class.php';

// Translations
$langs->loadLangs(array("admin", "rechercheentreprise@rechercheentreprise"));

// Initialize technical object to manage hooks of page. Note that conf->hooks_modules contains array of hook context
$hookmanager->initHooks(array('rechercheentreprisesetup', 'globalsetup'));

// Access control
if (!$user->admin) {
	accessforbidden();
}

// Parameters
$action = GETPOST('action', 'aZ09');


/*
 * Réglages
 */

$formSetup = new FormSetup($db);

// Annuaire utilisé
$formSetup->newItem('RECHERCHEENTREPRISE_ANNUAIRE_ID')->setAsSelect(array('0' => 'Recherche Entreprises (Insee)'));

// Nombre d'entreprises par page (25 au maximum pour l'API) et d'établissements par entreprise (100 au maximum)
$values = array(1, 2, 3, 4, 5, 6, 7, 8, 10, 15, 20, 25);
$formSetup->newItem('RECHERCHEENTREPRISE_NB_BY_PAGE')->setAsSelect(array_combine($values, $values));
$values = array(1, 2, 3, 4, 5, 6, 7, 8, 10, 15, 20, 30, 50, 100);
$formSetup->newItem('RECHERCHEENTREPRISE_NB_ETABLISSEMENT')->setAsSelect(array_combine($values, $values));

// Seulement les entreprises en activité + masque les établissements fermés
$formSetup->newItem('RECHERCHEENTREPRISE_ACTIF_ONLY')->setAsSelect(array('0' => $langs->trans('no'), '1' => $langs->trans('yes')));

// Rayon de la recherche par coordonnées GPS, en km
$item = $formSetup->newItem('RECHERCHEENTREPRISE_RADIUS');
$item->fieldAttr = array('type' => 'number', 'step' => '0.01', 'min' => '0.01', 'max' => '50');

// Casse des textes repris de l'API
$formSetup->newItem('RECHERCHEENTREPRISE_CASE_TITLE')->setAsTitle();
$TField = array(
	'title' => $langs->trans('RechercheEntrepriseCaseTitle'),
	'sentence' => $langs->trans('RechercheEntrepriseCaseSentence'),
	'raw' => $langs->trans('RechercheEntrepriseCaseRaw'),
);
foreach (array('RECHERCHEENTREPRISE_CASE_NAME', 'RECHERCHEENTREPRISE_CASE_ADDRESS') as $key) {
	$item = $formSetup->newItem($key);
	$item->fieldValue = getDolGlobalString($key, 'title');
	$item->setAsSelect($TField);
	$item->helpText = $langs->trans('RechercheEntrepriseCaseHelp');
}

// Correspondance entre les données de l'API et les dictionnaires de Dolibarr
$mapping = new RechercheEntrepriseMapping($db);
$mappinglists = array(
	array('RECHERCHEENTREPRISE_WORKFORCE_TITLE', RechercheEntrepriseMapping::PREFIX_WORKFORCE, RechercheEntrepriseMapping::WORKFORCE, 'c_effectif'),
	array('RECHERCHEENTREPRISE_TYPE_TITLE', RechercheEntrepriseMapping::PREFIX_TYPE, RechercheEntrepriseMapping::TYPE, 'c_typent'),
);
foreach ($mappinglists as list($title, $prefix, $defaults, $table)) {
	$formSetup->newItem($title)->setAsTitle();
	$options = array(RechercheEntrepriseMapping::NONE => $langs->trans('RechercheEntrepriseDoNotFill'));
	foreach ($mapping->getDictionary($table) as $code => $entry) {
		$options[$code] = $entry['label'];
	}
	foreach (array_keys($defaults) as $key) {
		$key = str_pad((string) $key, 2, '0', STR_PAD_LEFT);
		$item = $formSetup->newItem($prefix.$key);
		$item->fieldValue = $mapping->getCode($prefix, $key);
		$itemoptions = $options;
		if (!isset($itemoptions[$item->fieldValue])) {
			$itemoptions[$item->fieldValue] = $langs->trans('RechercheEntrepriseMissingEntry', $item->fieldValue);
		}
		$item->setAsSelect($itemoptions);
	}
}


/*
 * Actions
 */

include DOL_DOCUMENT_ROOT.'/core/actions_setmoduleoptions.inc.php';


/*
 * View
 */

$form = new Form($db);
$page_name = "RechercheEntrepriseSetup";

llxHeader('', $langs->trans($page_name));

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans("BackToModuleList").'</a>';
print load_fiche_titre($langs->trans($page_name), $linkback, 'title_setup');

$head = rechercheentrepriseAdminPrepareHead();
print dol_get_fiche_head($head, 'settings', $langs->trans($page_name), -1, "rechercheentreprise@rechercheentreprise");

print $formSetup->generateOutput(true);

print '<br>'.rechercheentrepriseScoreHelp();

print dol_get_fiche_end();

llxFooter();
$db->close();

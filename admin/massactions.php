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
 * \file    rechercheentreprise/admin/massactions.php
 * \ingroup rechercheentreprise
 * \brief   Actions de masse sur les tiers
 */

// Appels du script d'analyse : le jeton de la page doit rester valable d'un lot à l'autre
if (isset($_POST['action']) && in_array($_POST['action'], array('start', 'batch'), true) && !defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', 1);
}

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

global $conf, $db, $langs, $user;

// Libraries
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once '../lib/rechercheentreprise.lib.php';
require_once '../class/rechercheentreprisemassaction.class.php';

// Translations
$langs->loadLangs(array("admin", "companies", "errors", "rechercheentreprise@rechercheentreprise"));

// Access control
if (!$user->admin || !isModEnabled('rechercheentreprise')) {
	accessforbidden();
}

// Parameters
$action = GETPOST('action', 'aZ09');
$operation = GETPOST('operation', 'aZ09');
if (!in_array($operation, RechercheEntrepriseMassAction::OPERATIONS, true)) {
	// Sans action choisie, la page affiche seulement le tableau des actions
	$operation = '';
	$action = '';
}
$scope = GETPOST('scope', 'aZ09');
$toselect = array_filter(array_map('intval', (array) GETPOST('toselect', 'array')));
$page = max(0, GETPOSTINT('page'));
$unknownpage = max(0, GETPOSTINT('unknownpage'));
$limit = 100;

$massaction = new RechercheEntrepriseMassAction($db);
$baseurl = dol_buildpath('/rechercheentreprise/admin/massactions.php', 1);
$pageurl = $baseurl.'?operation='.$operation;

// Tri : par défaut, les meilleures correspondances d'abord, sinon l'ordre alphabétique
$withscore = $operation == RechercheEntrepriseMassAction::FIND;
$sortfield = GETPOST('sortfield', 'aZ09');
$sortorder = strtoupper(GETPOST('sortorder', 'aZ09')) == 'DESC' ? 'DESC' : 'ASC';
if (isset(RechercheEntrepriseMassAction::SORTS[$sortfield]) || isset(RechercheEntrepriseMassAction::UNKNOWN_SORTS[$sortfield])) {
	$pageurl .= '&sortfield='.$sortfield.'&sortorder='.strtolower($sortorder);
} else {
	$sortfield = '';
}
// Les deux listes de la page se trient séparément
$unknownsort = isset(RechercheEntrepriseMassAction::UNKNOWN_SORTS[$sortfield]) ? array($sortfield, $sortorder) : array('unknownname', 'ASC');
if (isset(RechercheEntrepriseMassAction::SORTS[$sortfield])) {
	$proposalsort = array($sortfield, $sortorder);
} else {
	$proposalsort = $withscore ? array('score', 'DESC') : array('name', 'ASC');
}


/*
 * Actions (le jeton CSRF est contrôlé par main.inc.php pour toutes les requêtes POST)
 */

if (($action == 'start' || $action == 'batch') && $_SERVER['REQUEST_METHOD'] == 'POST') {
	$ids = array_slice(array_filter(array_map('intval', explode(',', GETPOST('ids', 'alphanohtml')))), 0, $limit);
	if ($action == 'start') {
		$ok = $massaction->clear($operation, $ids);
		$result = array('total' => $massaction->countToAnalyze($operation, $scope, $ids), 'error' => $ok ? '' : $massaction->databaseError());
	} else {
		$result = $massaction->analyzeBatch($operation, $scope, GETPOSTINT('lastid'), $ids);
		if ($result['done'] && !$ids) {
			$massaction->setLastAnalysis($operation);
		}
	}
	top_httphead('application/json');
	print json_encode($result);
	$db->close();
	exit;
}

if (($action == 'apply' || $action == 'markprivate') && $_SERVER['REQUEST_METHOD'] == 'POST') {
	if (empty($toselect)) {
		setEventMessages($langs->trans('RechercheEntrepriseMassNothingChecked'), null, 'warnings');
	} else {
		$nb = ($action == 'apply' ? $massaction->apply($operation, $toselect, $user) : $massaction->markAsPrivate($toselect, $user));
		if ($nb) {
			setEventMessages($langs->trans('RechercheEntrepriseMassApplied', $nb), null, 'mesgs');
		}
		if ($massaction->errors) {
			setEventMessages(null, array_map('dol_escape_htmltag', $massaction->errors), 'errors');
		}
	}
	header('Location: '.$pageurl);
	exit;
}

if ($action == 'export') {
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="rechercheentreprise-'.$operation.'-'.dol_print_date(dol_now(), '%Y%m%d-%H%M').'.csv"');
	$out = fopen('php://output', 'w');
	fwrite($out, "\xEF\xBB\xBF");
	$columns = array('RechercheEntrepriseMassDateAnalysis', 'RechercheEntrepriseMassThirdpartyId', 'ThirdParty', 'RechercheEntrepriseMassField', 'RechercheEntrepriseMassCurrent', 'RechercheEntrepriseMassProposed', 'RechercheEntrepriseMassInfo', 'RechercheEntrepriseMassScore', 'Status', 'RechercheEntrepriseMassDateApply', 'User');
	fputcsv($out, array_map(array($langs, 'transnoentitiesnoconv'), $columns), ';', '"', '');
	$states = array('RechercheEntrepriseMassPending', 'RechercheEntrepriseMassDone', 'RechercheEntrepriseMassInfo');
	foreach ($massaction->fetchProposals($operation, array(0, 1, 2), 0, 0, array(), $proposalsort[0], $proposalsort[1]) as $row) {
		$line = array(
			dol_print_date($db->jdate($row->date_creation), 'dayhour'),
			$row->fk_soc,
			$row->name,
			$row->field ? $langs->transnoentitiesnoconv('RechercheEntrepriseMassField'.ucfirst($row->field)) : '',
			$massaction->label($row->field, $row->old_value),
			$massaction->label($row->field, $row->new_value),
			$row->info,
			$row->score === null ? '' : $row->score.' %',
			$langs->transnoentitiesnoconv($states[$row->status]),
			$row->date_apply ? dol_print_date($db->jdate($row->date_apply), 'dayhour') : '',
			$row->login,
		);
		// Un tableur ne doit pas interpréter un nom comme une formule
		fputcsv($out, array_map(function ($value) {
			return preg_match('/^[=+\-@\t\r]/', (string) $value) ? "'".$value : (string) $value;
		}, $line), ';', '"', '');
	}
	fclose($out);
	$db->close();
	exit;
}


/*
 * View
 */

$form = new Form($db);
$static = new Societe($db);
$title = "RechercheEntrepriseSetup";

llxHeader('', $langs->trans($title));

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans("BackToModuleList").'</a>';
print load_fiche_titre($langs->trans($title), $linkback, 'title_setup');

print dol_get_fiche_head(rechercheentrepriseAdminPrepareHead(), 'massactions', $langs->trans($title), -1, "rechercheentreprise@rechercheentreprise");

print '<p class="opacitymedium">'.$langs->trans('RechercheEntrepriseMassIntro').'</p>';

if (!$massaction->isTableReady()) {
	print '<div class="error">'.$langs->trans('RechercheEntrepriseMassTableMissing').'</div>';
	print dol_get_fiche_end();
	llxFooter();
	$db->close();
	exit;
}

if ($operation === '') {
	// Tableau des actions
	print '<div class="div-table-responsive"><table class="noborder centpercent"><tr class="liste_titre">';
	print '<td>'.$langs->trans('Action').'</td>';
	foreach (array('ToAnalyze', 'Pending', 'Info', 'Applied', 'LastAnalysis') as $key) {
		print '<td class="center">'.$langs->trans('RechercheEntrepriseMassColumn'.$key).'</td>';
	}
	print '<td></td></tr>';
	foreach (RechercheEntrepriseMassAction::OPERATIONS as $key) {
		$label = $langs->trans('RechercheEntrepriseMass'.ucfirst($key));
		$link = '<a href="'.dol_escape_htmltag($baseurl.'?operation='.$key).'">';
		$date = $massaction->getLastAnalysis($key);
		$nbpending = $massaction->countProposals($key, array(RechercheEntrepriseMassAction::STATUS_PENDING));
		print '<tr class="oddeven"><td>'.$form->textwithpicto($link.$label.'</a>', $langs->trans('RechercheEntrepriseMass'.ucfirst($key).'Help')).'</td>';
		print '<td class="center">'.$massaction->countToAnalyze($key, 'all').'</td>';
		print '<td class="center">'.($nbpending ? '<strong>'.$nbpending.'</strong>' : '0').'</td>';
		print '<td class="center">'.$massaction->countProposals($key, array(RechercheEntrepriseMassAction::STATUS_INFO)).'</td>';
		print '<td class="center">'.$massaction->countProposals($key, array(RechercheEntrepriseMassAction::STATUS_APPLIED)).'</td>';
		print '<td class="center">'.($date ? dol_print_date($date, 'dayhour') : '-').'</td>';
		print '<td class="right">'.$link.$langs->trans('RechercheEntrepriseMassOpen').'</a></td></tr>';
	}
	print '</table></div>';

	print dol_get_fiche_end();

	llxFooter();
	$db->close();
	exit;
}

print '<p><a href="'.dol_escape_htmltag($baseurl).'">'.img_picto('', 'back', 'class="pictofixedwidth"').$langs->trans('RechercheEntrepriseMassBack').'</a></p>';

// Analyse
print '<div class="info">'.$langs->trans('RechercheEntrepriseMass'.ucfirst($operation).'Help').'</div>';
if ($operation == RechercheEntrepriseMassAction::LETTERCASE) {
	print '<p><a href="'.dol_escape_htmltag(dol_buildpath('/rechercheentreprise/admin/setup.php', 1)).'">'.$langs->trans('RechercheEntrepriseMassCaseSetup').'</a></p>';
}
if ($withscore) {
	print '<p><a href="'.dol_escape_htmltag(dol_buildpath('/rechercheentreprise/admin/setup.php', 1)).'#re_score_help">'.$langs->trans('RechercheEntrepriseScoreLink').'</a></p>';
}
$texts = array();
foreach (array('Progress', 'Waiting', 'Failed', 'Stopped', 'Server') as $key) {
	$texts[lcfirst($key)] = $langs->transnoentitiesnoconv('RechercheEntrepriseMass'.$key, '%s', '%s');
}
print '<div id="re_analysis" data-url="'.dol_escape_htmltag($pageurl).'" data-token="'.currentToken().'" data-operation="'.$operation.'" data-texts="'.htmlspecialchars(json_encode($texts), ENT_QUOTES, 'UTF-8').'">';
$operations = array();
foreach (RechercheEntrepriseMassAction::OPERATIONS as $key) {
	$operations[$key] = $langs->trans('RechercheEntrepriseMass'.ucfirst($key));
}
print $langs->trans('RechercheEntrepriseMassAction').' '.$form->selectarray('re_operation', $operations, $operation, 0, 0, 0, '', 0, 0, 0, '', 'minwidth300').' &nbsp; ';
print $langs->trans('RechercheEntrepriseMassScope').' ';
$scopes = array('all' => $langs->trans('RechercheEntrepriseMassScopeAll'), 'customer' => $langs->trans('RechercheEntrepriseMassScopeCustomer'), 'supplier' => $langs->trans('RechercheEntrepriseMassScopeSupplier'));
print $form->selectarray('re_scope', $scopes, 'all', 0, 0, 0, '', 0, 0, 0, '', 'minwidth200');
print ' <button type="button" class="button" id="re_start">'.$langs->trans('RechercheEntrepriseMassAnalyze').'</button>';
// Avancement, sur sa propre ligne
print '<div style="margin-top: 10px"><progress id="re_progress" value="0" max="1" hidden></progress> <span id="re_message" aria-live="polite"></span>';
print ' <button type="button" class="button button-cancel" id="re_stop" style="display: none">'.$langs->trans('RechercheEntrepriseMassStop').'</button></div>';
print '</div><br>';

// Résultats
$nbpending = $massaction->countProposals($operation, array(RechercheEntrepriseMassAction::STATUS_PENDING));
$nbinfo = $massaction->countProposals($operation, array(RechercheEntrepriseMassAction::STATUS_INFO));
$nbapplied = $massaction->countProposals($operation, array(RechercheEntrepriseMassAction::STATUS_APPLIED));
$nbrows = $nbpending + $nbinfo;
$rows = $massaction->fetchProposals($operation, array(RechercheEntrepriseMassAction::STATUS_PENDING, RechercheEntrepriseMassAction::STATUS_INFO), $limit, $page * $limit, array(), $proposalsort[0], $proposalsort[1]);

print load_fiche_titre($langs->trans('RechercheEntrepriseMassResults', $nbpending, $nbinfo, $nbapplied), ($nbrows + $nbapplied) ? '<a href="'.dol_escape_htmltag($pageurl.'&action=export').'">'.img_picto('', 'download', 'class="pictofixedwidth"').$langs->trans('RechercheEntrepriseMassExport').'</a>' : '', '');

print '<form method="POST" action="'.dol_escape_htmltag($pageurl).'" class="re_form" data-confirm="'.dol_escape_htmltag($langs->transnoentitiesnoconv('RechercheEntrepriseMassConfirm', '%s')).'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="apply">';
print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td class="center" style="width: 40px">';
if ($nbpending && in_array($operation, RechercheEntrepriseMassAction::CHECK_ALL, true)) {
	print '<input type="checkbox" class="re_checkall" title="'.dol_escape_htmltag($langs->trans('RechercheEntrepriseMassCheckAll')).'" aria-label="'.dol_escape_htmltag($langs->trans('RechercheEntrepriseMassCheckAll')).'">';
}
print '</td>';
$columns = array('name' => 'ThirdParty', 'field' => 'RechercheEntrepriseMassField', 'oldvalue' => 'RechercheEntrepriseMassCurrent', 'newvalue' => 'RechercheEntrepriseMassProposed', 'info' => 'RechercheEntrepriseMassInfo');
if ($withscore) {
	$columns['score'] = 'RechercheEntrepriseMassScore';
}
foreach ($columns as $key => $label) {
	print getTitleFieldOfList($label, 0, $baseurl, $key, '', '&operation='.$operation, '', $proposalsort[0], $proposalsort[1], $key == 'score' ? 'center ' : '');
}
print '</tr>';
foreach ($rows as $row) {
	$static->id = (int) $row->fk_soc;
	$static->name = $row->name;
	$static->status = 1;
	print '<tr class="oddeven"><td class="center">';
	if ($row->status == RechercheEntrepriseMassAction::STATUS_PENDING) {
		print '<input type="checkbox" name="toselect[]" value="'.((int) $row->rowid).'" data-thirdparty="'.((int) $row->fk_soc).'">';
	}
	print '</td><td>'.$static->getNomUrl(1).' <span class="opacitymedium small">'.dol_escape_htmltag(trim($row->zip.' '.$row->town)).'</span></td>';
	print '<td>'.($row->field ? $langs->trans('RechercheEntrepriseMassField'.ucfirst($row->field)) : '').'</td>';
	print '<td>'.nl2br(dol_escape_htmltag($massaction->label($row->field, $row->old_value), 0, 1)).'</td>';
	print '<td><strong>'.nl2br(dol_escape_htmltag($massaction->label($row->field, $row->new_value), 0, 1)).'</strong></td>';
	print '<td>'.dol_escape_htmltag($row->info).'</td>';
	if ($withscore) {
		print '<td class="center nowraponall">'.($row->score === null ? '' : ((int) $row->score).' %').'</td>';
	}
	print '</tr>';
}
if (!$rows) {
	print '<tr class="oddeven"><td colspan="'.(count($columns) + 1).'" class="opacitymedium">'.$langs->trans('RechercheEntrepriseMassNoResult').'</td></tr>';
}
print '</table></div>';
print rechercheentreprisePagination($pageurl, 'page', $page, $limit, $nbrows);
if ($nbpending) {
	print '<div class="center"><button type="submit" class="button">'.$langs->trans('RechercheEntrepriseMassApply').'</button></div>';
}
print '</form>';

// Tiers dont on ne sait pas s'ils sont des particuliers
if ($operation == RechercheEntrepriseMassAction::FIND) {
	$nbunknown = $massaction->countGroup('unknown');
	print '<br>'.load_fiche_titre($langs->trans('RechercheEntrepriseMassUnknown', $nbunknown), '', '');
	print '<div class="info">'.$langs->trans('RechercheEntrepriseMassUnknownHelp', $massaction->countGroup('professional'), $massaction->countGroup('private')).'</div>';
	if ($nbunknown) {
		print '<form method="POST" action="'.dol_escape_htmltag($pageurl).'" class="re_form" id="re_unknown" data-confirm="'.dol_escape_htmltag($langs->transnoentitiesnoconv('RechercheEntrepriseMassConfirmPrivate', '%s')).'">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="markprivate">';
		print '<div class="div-table-responsive"><table class="noborder centpercent"><tr class="liste_titre"><td class="center" style="width: 40px"><input type="checkbox" class="re_checkall" title="'.dol_escape_htmltag($langs->trans('RechercheEntrepriseMassCheckAll')).'" aria-label="'.dol_escape_htmltag($langs->trans('RechercheEntrepriseMassCheckAll')).'"></td>';
		foreach (array('unknownname' => 'ThirdParty', 'unknowntown' => 'Town') as $key => $label) {
			print getTitleFieldOfList($label, 0, $baseurl, $key, '', '&operation='.$operation, '', $unknownsort[0], $unknownsort[1]);
		}
		print '</tr>';
		foreach ($massaction->fetchUnknown($limit, $unknownpage * $limit, $unknownsort[0], $unknownsort[1]) as $row) {
			$static->id = (int) $row->rowid;
			$static->name = $row->name;
			$static->status = 1;
			print '<tr class="oddeven"><td class="center"><input type="checkbox" name="toselect[]" value="'.((int) $row->rowid).'"></td>';
			print '<td>'.$static->getNomUrl(1).'</td><td>'.dol_escape_htmltag(trim($row->zip.' '.$row->town)).'</td></tr>';
		}
		print '</table></div>';
		print rechercheentreprisePagination($pageurl, 'unknownpage', $unknownpage, $limit, $nbunknown);
		print '<div class="center"><button type="button" class="button" id="re_search_unknown">'.$langs->trans('RechercheEntrepriseMassSearchUnknown').'</button> ';
		print '<button type="submit" class="button">'.$langs->trans('RechercheEntrepriseMassMarkPrivate').'</button></div>';
		print '</form>';
	}
}

print '<script type="module" src="'.dol_escape_htmltag(dol_buildpath('/rechercheentreprise/js/rechercheentreprise_massactions.js', 1)).'"></script>';

print dol_get_fiche_end();

llxFooter();
$db->close();

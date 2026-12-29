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
 * \file    rechercheentreprise/lib/rechercheentreprise.lib.php
 * \ingroup rechercheentreprise
 * \brief   Library files with common functions for RechercheEntreprise
 */

/**
 * Prepare admin pages header
 *
 * @return array
 */
function rechercheentrepriseAdminPrepareHead()
{
	global $langs, $conf;

	// global $db;
	// $extrafields = new ExtraFields($db);
	// $extrafields->fetch_name_optionals_label('myobject');

	$langs->load("rechercheentreprise@rechercheentreprise");

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/rechercheentreprise/admin/setup.php", 1);
	$head[$h][1] = $langs->trans("Settings");
	$head[$h][2] = 'settings';
	$h++;

	$head[$h][0] = dol_buildpath("/rechercheentreprise/admin/mapping.php", 1);
	$head[$h][1] = $langs->trans("RechercheEntrepriseMapping");
	$head[$h][2] = 'mapping';
	$h++;

	/*
	$head[$h][0] = dol_buildpath("/rechercheentreprise/admin/myobject_extrafields.php", 1);
	$head[$h][1] = $langs->trans("ExtraFields");
	$nbExtrafields = is_countable($extrafields->attributes['myobject']['label']) ? count($extrafields->attributes['myobject']['label']) : 0;
	if ($nbExtrafields > 0) {
		$head[$h][1] .= ' <span class="badge">' . $nbExtrafields . '</span>';
	}
	$head[$h][2] = 'myobject_extrafields';
	$h++;
	*/

	$head[$h][0] = dol_buildpath("/rechercheentreprise/admin/massactions.php", 1);
	$head[$h][1] = $langs->trans("RechercheEntrepriseMassActions");
	$head[$h][2] = 'massactions';
	$h++;

	$head[$h][0] = dol_buildpath("/rechercheentreprise/admin/about.php", 1);
	$head[$h][1] = 'Documentation';//$langs->trans("About");
	$head[$h][2] = 'about';
	$h++;

	// Show more tabs from modules
	// Entries must be declared in modules descriptor with line
	//$this->tabs = array(
	//	'entity:+tabname:Title:@rechercheentreprise:/rechercheentreprise/mypage.php?id=__ID__'
	//); // to add new tab
	//$this->tabs = array(
	//	'entity:-tabname:Title:@rechercheentreprise:/rechercheentreprise/mypage.php?id=__ID__'
	//); // to remove a tab
	complete_head_from_modules($conf, $langs, null, $head, $h, 'rechercheentreprise@rechercheentreprise');

	complete_head_from_modules($conf, $langs, null, $head, $h, 'rechercheentreprise@rechercheentreprise', 'remove');

	return $head;
}

/**
 * Liens vers les pages d'une liste
 *
 * @param	string	$url		Adresse de la page, avec déjà un paramètre
 * @param	string	$param		Nom du paramètre
 * @param	int		$page		Page affichée, à partir de 0
 * @param	int		$limit		Lignes par page
 * @param	int		$total		Nombre de lignes
 * @return	string
 */
function rechercheentreprisePagination($url, $param, $page, $limit, $total)
{
	$last = (int) ceil($total / $limit) - 1;
	if ($last < 1) {
		return '';
	}
	$out = '<div class="center">';
	if ($page > 0) {
		$out .= '<a href="'.dol_escape_htmltag($url.'&'.$param.'='.($page - 1)).'">&laquo;</a> ';
	}
	$out .= ($page + 1).' / '.($last + 1);
	if ($page < $last) {
		$out .= ' <a href="'.dol_escape_htmltag($url.'&'.$param.'='.($page + 1)).'">&raquo;</a>';
	}
	return $out.'</div>';
}

/**
 * Explication du taux de correspondance de l'action « Retrouver les SIREN/SIRET »
 *
 * @return string	HTML
 */
function rechercheentrepriseScoreHelp()
{
	global $langs;

	dol_include_once('/rechercheentreprise/class/rechercheentreprisemassaction.class.php');

	$out = '<div class="info" id="re_score_help"><strong>'.$langs->trans('RechercheEntrepriseMassScore').'</strong><br>';
	$out .= $langs->trans('RechercheEntrepriseScoreIntro').'<ul>';
	$out .= '<li>'.$langs->trans('RechercheEntrepriseScoreName', RechercheEntrepriseMassAction::SCORE_NAME).'</li>';
	$out .= '<li>'.$langs->trans('RechercheEntrepriseScoreZip', RechercheEntrepriseMassAction::SCORE_ZIP, RechercheEntrepriseMassAction::SCORE_ZIP_AREA).'</li>';
	$out .= '<li>'.$langs->trans('RechercheEntrepriseScoreTown', RechercheEntrepriseMassAction::SCORE_TOWN).'</li>';
	$out .= '<li>'.$langs->trans('RechercheEntrepriseScoreAddress', RechercheEntrepriseMassAction::SCORE_ADDRESS, RechercheEntrepriseMassAction::SCORE_STREET).'</li>';
	$out .= '</ul>'.$langs->trans('RechercheEntrepriseScoreNote', RechercheEntrepriseMassAction::SCORE_MIN_NAME, RechercheEntrepriseMassAction::SCORE_NAME).'</div>';
	return $out;
}

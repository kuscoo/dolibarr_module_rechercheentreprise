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
 * \file    rechercheentreprise/class/rechercheentreprisecase.class.php
 * \ingroup rechercheentreprise
 * \brief   Casse des textes écrits en majuscules
 */

/**
 * Casse des textes écrits en majuscules.
 * Mêmes règles que js/rechercheentreprise_case.js : toute modification est à faire dans les deux fichiers.
 */
class RechercheEntrepriseCase
{
	/** Sigles courants, toujours en majuscules */
	const ACRONYMS = 'SA SARL SAS SASU EURL EI EIRL SCI SNC SCP SCM SCOP SCIC SCEA SELARL SELAS SELAFA GIE GIP GAEC EARL GFA CUMA EPIC EHPAD MJC CCAS CIAS ESAT IME ITEP MAS FAM CAF CPAM URSSAF CHU CHR ONG AMAP OGEC UDAF ADMR APEI ADAPEI BTP ZA ZI ZAC ZAE BP CS TSA';
	/** Abréviations sans voyelle qui ne sont pas des sigles */
	const ABBREVIATIONS = 'ST STS DR MR MM MC MGR BD BLD FG PL SQ CH RTE CD';
	/** Mots de liaison, en minuscules sauf en début de texte */
	const SMALL_WORDS = 'DE DU DES LA LE LES ET EN AU AUX SUR SOUS UN UNE POUR PAR CHEZ DANS LES LEZ ES OU';
	/** Mots élidés : l'étoile, d'Arc */
	const ELISIONS = 'L D J S N M C T QU';
	/** Types de voie, en minuscules après le numéro */
	const STREET_TYPES = 'RUE AVENUE AV BOULEVARD BD BLD PLACE PL CHEMIN CHE CH ROUTE RTE IMPASSE IMP ALLEE ALLEES ALL QUAI COURS COUR SQUARE SQ PASSAGE PASS PAS ESPLANADE PROMENADE SENTIER SENTE VOIE VENELLE RUELLE MONTEE COTE CLOS FAUBOURG FG RESIDENCE LOTISSEMENT HAMEAU PARVIS PLAINE TRAVERSE CHAUSSEE DOMAINE LIEU ROND';

	/**
	 * @param	string		$value		Texte, sur une ou plusieurs lignes
	 * @param	string		$mode		'raw', 'title' ou 'sentence'
	 * @param	string[]	$acronyms	Sigles propres à l'entreprise
	 * @return	string					Texte inchangé s'il contient déjà des minuscules
	 */
	public static function apply($value, $mode, $acronyms = array())
	{
		if (!in_array($mode, array('title', 'sentence'), true) || $value !== mb_strtoupper($value, 'UTF-8')) {
			return $value;
		}
		$extra = array();
		foreach (array_filter($acronyms) as $acronym) {
			$extra[] = mb_strtoupper($acronym, 'UTF-8');
		}
		$lines = array();
		foreach (explode("\n", $value) as $line) {
			$lines[] = self::convertLine($line, $mode, $extra);
		}
		return implode("\n", $lines);
	}

	/**
	 * @param	string	$word	Mot
	 * @param	string	$list	Mots séparés par des espaces
	 * @return	bool
	 */
	private static function in($word, $list)
	{
		return strpos(' '.$list.' ', ' '.$word.' ') !== false;
	}

	/**
	 * @param	string		$word	Mot
	 * @param	string[]	$extra	Sigles propres à l'entreprise
	 * @return	bool
	 */
	private static function isAcronym($word, $extra)
	{
		if (self::in($word, self::ACRONYMS) || in_array($word, $extra, true)) {
			return true;
		}
		if (preg_match('/^(?=..)X{0,3}(IX|IV|V?I{0,3})$/', $word)) {
			return true; // Chiffres romains
		}
		return preg_match('/^[B-DF-HJ-NP-TV-XZ]{2,5}$/', $word) && !self::in($word, self::ABBREVIATIONS); // Aucune voyelle
	}

	/**
	 * @param	string	$word	Mot en majuscules
	 * @return	string
	 */
	private static function capitalize($word)
	{
		return mb_substr($word, 0, 1, 'UTF-8').mb_strtolower(mb_substr($word, 1, null, 'UTF-8'), 'UTF-8');
	}

	/**
	 * @param	string		$line	Ligne
	 * @param	string		$mode	'title' ou 'sentence'
	 * @param	string[]	$extra	Sigles propres à l'entreprise
	 * @return	string
	 */
	private static function convertLine($line, $mode, $extra)
	{
		// Indices pairs : séparateurs, indices impairs : mots
		$parts = preg_split('/([\p{L}\p{N}]+)/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE);
		if ($parts === false) {
			return $line;
		}
		$words = $parts;
		for ($i = 1; $i < count($parts); $i += 2) {
			$word = $words[$i];
			$previous = $i > 1 ? $words[$i - 2] : '';
			$beforeprevious = $i > 3 ? $words[$i - 4] : '';
			$first = $i == 1;
			$lower = mb_strtolower($word, 'UTF-8');

			if (preg_match('/\d/', $word) || self::isAcronym($word, $extra)) {
				continue;
			}
			if (preg_match('/^[\'’]/u', $words[$i + 1]) && self::in($word, self::ELISIONS)) {
				$parts[$i] = $first ? self::capitalize($word) : $lower;
			} elseif ($word === 'S' && preg_match('/[\'’]$/u', $words[$i - 1])) {
				$parts[$i] = 's'; // Donald's
			} elseif (mb_strlen($word, 'UTF-8') == 1) {
				continue; // Indice de répétition, bâtiment, initiale
			} elseif (in_array($word, array('BIS', 'TER', 'QUATER'), true) && preg_match('/^\d+$/', $previous)) {
				$parts[$i] = $lower;
			} elseif ($first) {
				$parts[$i] = self::capitalize($word);
			} else {
				// 9 rue, 9 bis rue, 9 B rue
				$afternumber = preg_match('/^\d+[A-Z]?$/', $previous)
					|| (preg_match('/^([A-Z]|BIS|TER|QUATER)$/', $previous) && preg_match('/^\d+$/', $beforeprevious));
				$small = $mode == 'sentence' || self::in($word, self::SMALL_WORDS) || ($afternumber && self::in($word, self::STREET_TYPES));
				$parts[$i] = $small ? $lower : self::capitalize($word);
			}
		}
		return implode('', $parts);
	}
}

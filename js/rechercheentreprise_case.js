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
 * Casse des textes de l'API, fournis en majuscules et sans accents.
 *
 * Mêmes règles que class/rechercheentreprisecase.class.php : toute modification est à faire dans les deux fichiers.
 * Modes : "raw" (tel quel), "title" (majuscules initiales), "sentence" (première lettre seulement).
 */

/** Sigles courants, toujours en majuscules */
const ACRONYMS = new Set(("SA SARL SAS SASU EURL EI EIRL SCI SNC SCP SCM SCOP SCIC SCEA SELARL SELAS SELAFA GIE GIP GAEC EARL GFA CUMA EPIC "
	+ "EHPAD MJC CCAS CIAS ESAT IME ITEP MAS FAM CAF CPAM URSSAF CHU CHR ONG AMAP OGEC UDAF ADMR APEI ADAPEI BTP ZA ZI ZAC ZAE BP CS TSA").split(" "));
/** Abréviations sans voyelle qui ne sont pas des sigles */
const ABBREVIATIONS = new Set("ST STS DR MR MM MC MGR BD BLD FG PL SQ CH RTE CD".split(" "));
/** Mots de liaison, en minuscules sauf en début de texte */
const SMALL_WORDS = new Set("DE DU DES LA LE LES ET EN AU AUX SUR SOUS UN UNE POUR PAR CHEZ DANS LES LEZ ES OU".split(" "));
/** Mots élidés : l'étoile, d'Arc */
const ELISIONS = new Set("L D J S N M C T QU".split(" "));
/** Types de voie, en minuscules après le numéro */
const STREET_TYPES = new Set(("RUE AVENUE AV BOULEVARD BD BLD PLACE PL CHEMIN CHE CH ROUTE RTE IMPASSE IMP ALLEE ALLEES ALL QUAI COURS COUR SQUARE SQ "
	+ "PASSAGE PASS PAS ESPLANADE PROMENADE SENTIER SENTE VOIE VENELLE RUELLE MONTEE COTE CLOS FAUBOURG FG RESIDENCE LOTISSEMENT HAMEAU "
	+ "PARVIS PLAINE TRAVERSE CHAUSSEE DOMAINE LIEU ROND").split(" "));
const REPETITIONS = new Set(["BIS", "TER", "QUATER"]);

function isAcronym(word, extra) {
	if (ACRONYMS.has(word) || extra.has(word)) return true;
	if (/^(?=..)X{0,3}(IX|IV|V?I{0,3})$/.test(word)) return true; // Chiffres romains
	return /^[B-DF-HJ-NP-TV-XZ]{2,5}$/.test(word) && !ABBREVIATIONS.has(word); // Aucune voyelle : BNP, SNCF...
}

const lower = (word) => word.toLocaleLowerCase("fr");
const capitalize = (word) => word.charAt(0) + lower(word.slice(1));

function convertLine(line, mode, acronyms) {
	const words = line.match(/[\p{L}\p{N}]+/gu) ?? [];
	let index = -1;
	return line.replace(/[\p{L}\p{N}]+/gu, (word, offset) => {
		index++;
		const next = line.charAt(offset + word.length);
		if (/\d/.test(word) || isAcronym(word, acronyms)) return word;

		const first = index === 0;
		if ((next === "'" || next === "’") && ELISIONS.has(word)) return first ? capitalize(word) : lower(word);
		if (word === "S" && /['’]/.test(line.charAt(offset - 1))) return "s"; // Donald's
		if (word.length === 1) return word; // Indice de répétition, bâtiment, initiale
		if (REPETITIONS.has(word) && /^\d+$/.test(words[index - 1] ?? "")) return lower(word);
		if (first) return capitalize(word);
		if (mode === "sentence") return lower(word);

		// 9 rue, 9 bis rue, 9 B rue
		const afterNumber = /^\d+[A-Z]?$/.test(words[index - 1])
			|| (/^([A-Z]|BIS|TER|QUATER)$/.test(words[index - 1]) && /^\d+$/.test(words[index - 2] ?? ""));
		if (SMALL_WORDS.has(word) || (afterNumber && STREET_TYPES.has(word))) return lower(word);
		return capitalize(word);
	});
}

/**
 * @param {string} value		Texte de l'API, sur une ou plusieurs lignes
 * @param {string} mode			"raw", "title" ou "sentence"
 * @param {string[]} acronyms	Sigles propres à l'entreprise
 * @return {string}
 */
export function applyCase(value, mode, acronyms = []) {
	// Un texte qui contient déjà des minuscules a été saisi volontairement ainsi
	if (!["title", "sentence"].includes(mode) || value !== value.toLocaleUpperCase("fr")) return value;
	const extra = new Set(acronyms.filter(Boolean).map((acronym) => acronym.toLocaleUpperCase("fr")));
	return value.split("\n").map((line) => convertLine(line, mode, extra)).join("\n");
}

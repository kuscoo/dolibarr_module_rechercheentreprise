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
 * Remplissage de la fiche tiers à partir d'un résultat de l'API Recherche d'entreprises.
 *
 * Remplace les modules webpack 181 et 91 de Fetch Annuaires (Herm Bru), dont il garde l'interface :
 * triggerElements, initialData() et exportDataHandler().
 */

import { applyCase } from "./rechercheentreprise_case.js";

const PREFIX = "RECHERCHEENTREPRISE_";

/** Texte d'une donnée de l'API : vide si elle manque ou si elle est masquée ([ND], [NON-DIFFUSIBLE], [PROTÉGÉ]) */
export function text(value) {
	return String(value ?? "").replace(/\[(ND|NON[- ]DIFFUSIBLE|PROT[ÉE]G[ÉE]E?)\]/g, "").replace(/\s+/g, " ").trim();
}

function join(...values) {
	return values.map(text).filter(Boolean).join(" ");
}

/** Code de département de Dolibarr à partir du code Insee de la commune */
export function stateCode(commune) {
	const code = text(commune);
	if (code.startsWith("977")) return "97133"; // Saint-Barthélemy
	if (code.startsWith("978")) return "97150"; // Saint-Martin
	return code.startsWith("97") ? code.slice(0, 3) : code.slice(0, 2);
}

/** Numéro de TVA français calculé à partir du SIREN */
export function vatNumber(siren) {
	return "FR" + String((12 + 3 * (Number(siren) % 97)) % 97).padStart(2, "0") + siren;
}

/** Catégorie utilisée pour choisir le type de tiers */
export function companyCategory(company) {
	const complements = company.complements ?? {};
	if (complements.est_administration || /^7/.test(text(company.nature_juridique))) return "ADMINISTRATION";
	if (complements.est_association || /^92/.test(text(company.nature_juridique))) return "ASSOCIATION";
	const category = text(company.categorie_entreprise);
	if (category === "GE" || category === "ETI") return category;
	const workforce = text(company.tranche_effectif_salarie);
	if (/^0[0-3]$/.test(workforce)) return "TPE";
	return /^[1-5]\d$/.test(workforce) ? "PME" : "";
}

function aliasOf(establishment, name) {
	const signs = [establishment.liste_enseignes ?? []].flat().map(text);
	const candidates = signs.some(Boolean) ? signs : [text(establishment.nom_commercial)];
	return [...new Set(candidates)].filter((sign) => sign && sign !== name).join(", ");
}

/** Données communes au siège et aux autres établissements */
function common(company, establishment) {
	const fullName = text(company.nom_complet);
	const shortName = text(company.nom_raison_sociale);
	const name = fullName && fullName.length <= 128 ? fullName : shortName || fullName;
	return {
		name: name.slice(0, 128),
		alias: aliasOf(establishment, name),
		siren: text(company.siren),
		siret: text(establishment.siret),
		// Dolibarr enregistre le code sans point (5 caractères) et l'ajoute à l'affichage
		naf: (text(establishment.activite_principale_naf25) || text(company.activite_principale_naf25)).replace(/\W/g, ""),
		state: stateCode(establishment.commune),
	};
}

function fromHeadOffice(company) {
	const office = company.siege;
	const street = join(office.numero_voie, office.indice_repetition, office.type_voie, office.libelle_voie);
	const lines = [text(office.complement_adresse), street, text(office.distribution_speciale)].filter(Boolean);
	const hasCedex = text(office.cedex) && text(office.libelle_cedex);
	return {
		...common(company, office),
		address: lines.join("\n") || establishmentAddress(office),
		zip: hasCedex ? text(office.cedex) : text(office.code_postal),
		town: hasCedex ? text(office.libelle_cedex) : join(office.libelle_commune, office.libelle_commune_etranger),
		foreignCountry: text(office.code_pays_etranger),
	};
}

/** L'API ne donne l'adresse des établissements que sur une ligne : on retire le code postal et la ville */
function establishmentAddress(establishment) {
	const address = text(establishment.adresse);
	const zip = text(establishment.code_postal);
	const end = zip ? ` ${address}`.lastIndexOf(` ${zip} `) : -1;
	return end < 0 ? address : address.slice(0, end).trim();
}

function fromEstablishment(company, establishment) {
	return {
		...common(company, establishment),
		address: establishmentAddress(establishment),
		zip: text(establishment.code_postal),
		town: text(establishment.libelle_commune),
		foreignCountry: "",
	};
}

function readConf(name) {
	return document.getElementById(PREFIX + name)?.value;
}

export default class ThirdpartyForm {
	/**
	 * @param {function(string): string} countryLabel	Libellé « PAYS (XX) » d'un code pays Insee
	 */
	constructor(countryLabel) {
		this.countryLabel = countryLabel;
		this.form = document.getElementsByName("formsoc")[0];
		this.conf = JSON.parse(readConf("FORM_DATA") || "{}");
		this.triggerElements = this.createButton(this.field("name"), "search_annuaire_entreprise", this.label("search"));
		this.exportDataHandler = this.fill;

		const vat = this.field("tva_intra");
		if (vat && this.isFrance()) {
			const button = this.createButton(vat, "generateTVANumber", "G", this.label("vatTitle"));
			button.addEventListener("click", () => this.generateVat());
		}
	}

	field(name) {
		return this.form.elements.namedItem(name);
	}

	label(key, ...values) {
		return values.reduce((label, value) => label.replace("%s", () => value), this.conf.labels?.[key] ?? key);
	}

	createButton(input, id, content, title = "") {
		const button = document.createElement("button");
		Object.assign(button, { type: "button", className: "bt_annuaire", id, title, textContent: content });
		input.after(button);
		requestAnimationFrame(() => button.setAttribute("show", ""));
		return button;
	}

	notify(messages) {
		if (!messages.length) return;
		if (window.jQuery?.jnotify) {
			const box = document.createElement("div");
			box.textContent = messages.join("\n"); // jnotify attend du HTML
			window.jQuery.jnotify(box.innerHTML.replace(/\n/g, "<br>"), "warning", true);
		} else {
			window.alert(messages.join("\n"));
		}
	}

	countryText() {
		const country = this.field("country_id");
		return country?.options?.[country.selectedIndex]?.text.trim() ?? "";
	}

	isFrance() {
		return this.countryText().endsWith("(FR)");
	}

	generateVat() {
		const siren = (this.field("idprof1")?.value ?? "").replace(/\s/g, "");
		if (/^\d{9}$/.test(siren)) {
			this.field("tva_intra").value = vatNumber(siren);
		} else {
			this.notify([this.label("vatNeedsSiren")]);
		}
	}

	/** Recherche lancée à l'ouverture de la fenêtre : SIRET, sinon SIREN, sinon nom */
	initialData() {
		const siret = (this.field("idprof2")?.value ?? "").replace(/\s/g, "");
		const siren = (this.field("idprof1")?.value ?? "").replace(/\s/g, "");
		const name = this.field("name").value.trim();
		return {
			q: /^\d{14}$/.test(siret) ? siret : (/^\d{9}$/.test(siren) ? siren : name),
			per_page: Number(readConf("NB_BY_PAGE")),
			limite_matching_etablissements: Number(readConf("NB_ETABLISSEMENT")),
			etat_administratif: readConf("ACTIF_ONLY") === "1" ? "A" : "",
			radius: Number(readConf("RADIUS")),
		};
	}

	setValue(name, value) {
		const field = this.field(name);
		if (field) field.value = value;
	}

	/** Remplit un champ encore vide. Retourne false si le champ contient déjà une autre valeur. */
	setIfEmpty(name, value) {
		const field = this.field(name);
		if (!field || !value) return true;
		if (field.value.trim()) return field.value.replace(/\s/g, "") === value;
		field.value = value;
		return true;
	}

	/** Sélectionne une entrée si elle existe dans la liste. Retourne false si elle n'existe pas. */
	select(name, value) {
		const field = this.field(name);
		if (!field?.options) return true;
		if (![...field.options].some((option) => option.value === String(value) && !option.disabled)) return false;
		field.value = String(value);
		window.jQuery?.(field).trigger("change");
		return true;
	}

	isUnselected(name) {
		return ["", "0", "-1"].includes(this.field(name)?.value ?? "");
	}

	/** Forme juridique, effectif et type de tiers : selon les dictionnaires, seulement si rien n'est choisi */
	fillDictionaries(company) {
		const messages = [];

		const legalForm = text(company.nature_juridique);
		if (/^\d{4}$/.test(legalForm) && this.field("forme_juridique_code")?.options && this.isUnselected("forme_juridique_code")) {
			// Code Insee complet s'il a été ajouté au dictionnaire, sinon les deux premiers chiffres (cas standard)
			if (!this.select("forme_juridique_code", legalForm) && !this.select("forme_juridique_code", Number(legalForm.slice(0, 2)))) {
				messages.push(this.label("legalFormMissing", legalForm));
			}
		}

		const lists = [
			["effectif_id", this.conf.workforce?.[text(company.tranche_effectif_salarie)], "workforceMissing"],
			["typent_id", this.conf.type?.[companyCategory(company)], "typeMissing"],
		];
		for (const [name, id, label] of lists) {
			if (id === undefined || !this.field(name)?.options || !this.isUnselected(name)) continue;
			if (!id || !this.select(name, id)) messages.push(this.label(label));
		}
		return messages;
	}

	fillCountry(foreignCountry) {
		if (!foreignCountry) {
			if (this.isFrance() || !this.field("country_id")) return [];
			return [this.label("checkCountry")];
		}
		const code = this.countryLabel(foreignCountry).match(/\([A-Z]{2}\)$/)?.[0];
		const country = this.field("country_id");
		const option = code && [...(country?.options ?? [])].find((item) => item.text.trim().endsWith(code));
		if (!option) return [this.label("checkCountry")];
		// Dolibarr recharge la fiche quand le pays change : à faire en dernier
		if (option.value !== country.value) this.select("country_id", option.value);
		return [];
	}

	fill(event) {
		const { entreprise: company, etablissement } = event.detail;
		const index = Number.parseInt(etablissement, 10);
		const data = Number.isInteger(index) ? fromEstablishment(company, company.matching_etablissements[index]) : fromHeadOffice(company);
		const messages = [];

		const oldSiret = (this.field("idprof2")?.value ?? "").replace(/\s/g, "");
		const oldSiren = (this.field("idprof1")?.value ?? "").replace(/\s/g, "") || oldSiret.slice(0, 9);
		if (oldSiret && oldSiret !== data.siret
			&& !window.confirm(this.label("confirmReplace", this.field("name").value, oldSiret, data.name, data.siret))) {
			event.preventDefault();
			return;
		}

		const acronyms = [text(company.sigle)];
		for (const key of ["name", "alias"]) data[key] = applyCase(data[key], readConf("CASE_NAME"), acronyms);
		for (const key of ["address", "town"]) data[key] = applyCase(data[key], readConf("CASE_ADDRESS"), acronyms);

		// Identité de l'établissement choisi : toujours remplacée
		this.setValue("idprof1", data.siren);
		this.setValue("idprof2", data.siret);
		if (data.naf || oldSiret !== data.siret) this.setValue("idprof3", data.naf);
		this.setValue("name_alias", data.alias);
		// Donnée absente ou masquée : on garde la saisie, sauf si elle décrit un autre établissement
		const replaced = oldSiret && oldSiret !== data.siret;
		if (data.name) this.setValue("name", data.name);
		if (data.address || replaced) this.setValue("address", data.address);
		if (data.zip || replaced) this.setValue("zipcode", data.zip);
		if (data.town || replaced) this.setValue("town", data.town);
		if (!this.select("state_id", this.conf.states?.[data.state] ?? 0)) this.select("state_id", 0);

		// Champs complémentaires : seulement s'ils sont vides
		const vat = text([company.tva ?? []].flat()[0]);
		const rna = text(company.complements?.identifiant_association);
		const keptVat = !this.setIfEmpty("tva_intra", vat);
		const keptRna = !this.setIfEmpty("idprof6", /^W\w{9}$/.test(rna) ? rna : "");
		messages.push(...this.fillDictionaries(company));
		if (keptVat || keptRna || (oldSiren && oldSiren !== data.siren)) messages.push(this.label("checkKept"));

		messages.push(...this.fillCountry(data.foreignCountry));
		this.notify(messages);
	}
}

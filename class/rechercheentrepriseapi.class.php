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
 * \file    rechercheentreprise/class/rechercheentrepriseapi.class.php
 * \ingroup rechercheentreprise
 * \brief   Appels de l'API Recherche d'entreprises depuis le serveur
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';

/**
 * Erreur d'appel de l'API. Le code vaut 429 quand la limite de requêtes est atteinte.
 */
class RechercheEntrepriseApiException extends Exception
{
}

/**
 * Appels de l'API Recherche d'entreprises depuis le serveur (actions de masse)
 */
class RechercheEntrepriseApi
{
	const URL = 'https://recherche-entreprises.api.gouv.fr/search';

	/** Pause avant chaque appel, en microsecondes : l'API accepte 7 requêtes par seconde */
	const DELAY = 200000;

	/**
	 * Texte d'une donnée de l'API : vide si elle manque ou si l'entreprise a demandé à la masquer ([ND])
	 *
	 * @param	mixed	$value	Donnée
	 * @return	string
	 */
	public static function text($value)
	{
		return is_scalar($value) ? trim(preg_replace('/\s+/', ' ', str_replace('[ND]', '', (string) $value))) : '';
	}

	/**
	 * @param	array<string,string|int>	$params		Paramètres de recherche
	 * @return	array<int,array<string,mixed>>			Entreprises trouvées
	 * @throws	RechercheEntrepriseApiException
	 */
	public function search($params)
	{
		usleep(self::DELAY);
		$result = getURLContent(self::URL.'?'.http_build_query($params), 'GET', '', 1, array('Accept: application/json'), array('https'));
		$code = empty($result['http_code']) ? 0 : (int) $result['http_code'];
		$data = $code == 200 ? json_decode($result['content'], true) : null;
		if (!is_array($data) || !isset($data['results']) || !is_array($data['results'])) {
			throw new RechercheEntrepriseApiException('HTTP '.$code.' '.(empty($result['curl_error_msg']) ? '' : $result['curl_error_msg']), $code);
		}
		return $data['results'];
	}

	/**
	 * Entreprise et établissement correspondant exactement à un numéro
	 *
	 * @param	string	$number		SIREN (établissement = siège) ou SIRET
	 * @return	array{company:array<string,mixed>,establishment:array<string,mixed>}|null	null si introuvable
	 * @throws	RechercheEntrepriseApiException
	 */
	public function fetchByNumber($number)
	{
		foreach ($this->search(array('q' => $number, 'per_page' => 5, 'limite_matching_etablissements' => 10)) as $company) {
			if (self::text($company['siren'] ?? '') !== substr($number, 0, 9)) {
				continue;
			}
			$office = $company['siege'] ?? array();
			if (strlen($number) == 9) {
				return array('company' => $company, 'establishment' => $office);
			}
			foreach (array_merge(array($office), $company['matching_etablissements'] ?? array()) as $establishment) {
				if (self::text($establishment['siret'] ?? '') === $number) {
					return array('company' => $company, 'establishment' => $establishment);
				}
			}
		}
		return null;
	}
}

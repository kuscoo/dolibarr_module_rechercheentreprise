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
	/** @var int Délai demandé par l'API avant la requête suivante, en secondes (0 si aucun) */
	public $retryafter = 0;
}

/**
 * Appels de l'API Recherche d'entreprises depuis le serveur (actions de masse)
 */
class RechercheEntrepriseApi
{
	const URL = 'https://recherche-entreprises.api.gouv.fr/search';

	/** Intervalle entre deux requêtes, en microsecondes : l'API accepte 7 requêtes par seconde */
	const DELAY = 200000;

	/** L'API demande un User-Agent explicite. Il ne contient aucune donnée sur l'installation. */
	const USER_AGENT = 'Dolibarr module RechercheEntreprise';

	/**
	 * Attend son tour. L'intervalle est commun à toutes les analyses en cours sur ce Dolibarr.
	 *
	 * @return void
	 */
	private static function throttle()
	{
		$dir = DOL_DATA_ROOT.'/rechercheentreprise/temp';
		dol_mkdir($dir);
		$handle = @fopen($dir.'/api.lock', 'c+');
		if (!$handle || !flock($handle, LOCK_EX)) {
			usleep(self::DELAY);
			return;
		}
		$elapsed = (int) ((microtime(true) - (float) stream_get_contents($handle)) * 1000000);
		if ($elapsed < self::DELAY) {
			usleep(min(self::DELAY, self::DELAY - $elapsed));
		}
		ftruncate($handle, 0);
		rewind($handle);
		fwrite($handle, sprintf('%.6F', microtime(true)));
		fclose($handle); // Libère aussi le verrou
	}

	/**
	 * Texte d'une donnée de l'API : vide si elle manque ou si elle est masquée ([ND], [NON-DIFFUSIBLE], [PROTÉGÉ])
	 *
	 * @param	mixed	$value	Donnée
	 * @return	string
	 */
	public static function text($value)
	{
		return is_scalar($value) ? trim(preg_replace('/\s+/', ' ', preg_replace('/\[(ND|NON[- ]DIFFUSIBLE|PROT[ÉE]G[ÉE]E?)\]/u', '', (string) $value))) : '';
	}

	/**
	 * Adresse d'un établissement (même règle que dans js/rechercheentreprise_form.js)
	 *
	 * @param	array<string,mixed>	$establishment	Siège ou autre établissement
	 * @return	array{address:string,zip:string,town:string,state:string}
	 */
	public static function address($establishment)
	{
		$get = function ($key) use ($establishment) {
			return self::text($establishment[$key] ?? '');
		};
		$street = implode(' ', array_filter(array($get('numero_voie'), $get('indice_repetition'), $get('type_voie'), $get('libelle_voie')), 'strlen'));
		$address = implode("\n", array_filter(array($get('complement_adresse'), $street, $get('distribution_speciale')), 'strlen'));
		if ($address === '') {
			// Hors siège, l'adresse est sur une seule ligne : on retire le code postal et la ville
			$address = $get('adresse');
			$end = $get('code_postal') !== '' ? strrpos(' '.$address, ' '.$get('code_postal').' ') : false;
			if ($end !== false) {
				$address = trim(substr($address, 0, $end));
			}
		}
		$cedex = $get('cedex') !== '' && $get('libelle_cedex') !== '';
		$commune = $get('commune');
		if (strpos($commune, '977') === 0) {
			$state = '97133'; // Saint-Barthélemy
		} elseif (strpos($commune, '978') === 0) {
			$state = '97150'; // Saint-Martin
		} else {
			$state = substr($commune, 0, strpos($commune, '97') === 0 ? 3 : 2);
		}
		return array(
			'address' => $address,
			'zip' => $cedex ? $get('cedex') : $get('code_postal'),
			'town' => $cedex ? $get('libelle_cedex') : $get('libelle_commune'),
			'state' => $state,
		);
	}

	/**
	 * @param	array<string,string|int>	$params		Paramètres de recherche
	 * @return	array<int,array<string,mixed>>			Entreprises trouvées
	 * @throws	RechercheEntrepriseApiException
	 */
	public function search($params)
	{
		self::throttle();
		$retryafter = 0;
		// Lecture de l'en-tête Retry-After, en secondes ou sous forme de date (option ignorée par les anciennes versions de Dolibarr)
		$options = !defined('CURLOPT_HEADERFUNCTION') ? array() : array(CURLOPT_HEADERFUNCTION => function ($ch, $header) use (&$retryafter) {
			if (preg_match('/^Retry-After:\s*(.+?)\s*$/i', $header, $reg)) {
				$retryafter = ctype_digit($reg[1]) ? (int) $reg[1] : max(0, (int) strtotime($reg[1]) - time());
			}
			return strlen($header);
		});
		$headers = array('Accept: application/json', 'User-Agent: '.self::USER_AGENT);
		$result = getURLContent(self::URL.'?'.http_build_query($params), 'GET', '', 1, $headers, array('https'), 0, -1, 0, 0, $options);
		$code = empty($result['http_code']) ? 0 : (int) $result['http_code'];
		if ($code == 400) {
			// Critère refusé, par exemple un code postal qui n'existe pas : ne doit pas arrêter toute l'analyse
			dol_syslog(__METHOD__.' '.$result['content'], LOG_WARNING);
			return array();
		}
		$data = $code == 200 ? json_decode($result['content'], true) : null;
		if (!is_array($data) || !isset($data['results']) || !is_array($data['results'])) {
			$exception = new RechercheEntrepriseApiException('HTTP '.$code.' '.(empty($result['curl_error_msg']) ? '' : $result['curl_error_msg']), $code);
			$exception->retryafter = $retryafter;
			throw $exception;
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

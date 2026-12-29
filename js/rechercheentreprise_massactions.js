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
 * Actions de masse : analyse par petits lots, avec avancement, arrêt et reprise.
 */

const analysis = document.getElementById("re_analysis");
const texts = JSON.parse(analysis.dataset.texts);
const start = document.getElementById("re_start");
const stop = document.getElementById("re_stop");
const progress = document.getElementById("re_progress");
const message = document.getElementById("re_message");

/** Attente avant chaque nouvel essai, en secondes, sauf si l'API en demande une plus longue */
const RETRY_DELAYS = [5, 10, 20, 30, 30];

let stopped = false;

function wait(delay) {
	return new Promise((resolve) => setTimeout(resolve, delay));
}

function format(text, ...values) {
	return values.reduce((result, value) => result.replace("%s", () => value), text);
}

async function call(action, params) {
	const body = new URLSearchParams({ token: analysis.dataset.token, action, operation: analysis.dataset.operation, ...params });
	const response = await fetch(analysis.dataset.url, { method: "POST", body });
	if (!response.ok) throw new Error(format(texts.server, response.status));
	return response.json();
}

async function analyze(ids = "") {
	const params = { scope: ids ? "all" : document.getElementById("re_scope").value, ids };
	const buttons = document.querySelectorAll("#re_operation, #re_scope, #re_start, #re_search_unknown, .re_form button");
	stopped = false;
	buttons.forEach((button) => { button.disabled = true; });
	stop.style.display = "";
	progress.hidden = false;
	// Lancée depuis la liste des tiers indéterminés, l'analyse serait hors de l'écran
	analysis.scrollIntoView({ block: "center" });
	try {
		const { total, error } = await call("start", params);
		if (error) throw new Error(error);
		progress.max = Math.max(total, 1);
		let lastid = 0;
		let count = 0;
		let retries = 0;
		while (!stopped) {
			message.textContent = format(texts.progress, count, total);
			const result = await call("batch", { ...params, lastid });
			lastid = result.lastid;
			count += result.processed;
			progress.value = count;
			if (result.error) {
				// Limite de requêtes atteinte ou panne passagère : on attend, puis on reprend au même tiers
				if (result.fatal || retries >= RETRY_DELAYS.length) throw new Error(result.error);
				const delay = Math.max(RETRY_DELAYS[retries++], result.retryafter);
				for (let left = delay; left > 0 && !stopped; left--) {
					message.textContent = `${result.error} ${format(texts.waiting, left)}`;
					await wait(1000);
				}
				continue;
			}
			retries = 0;
			if (result.done) break;
		}
		window.location.href = analysis.dataset.url;
	} catch (error) {
		message.textContent = format(texts.failed, error.message);
		buttons.forEach((button) => { button.disabled = false; });
		stop.style.display = "none";
	}
}

// Changer d'action ouvre sa page, avec son aide et ses propositions (jQuery : événement émis par select2)
window.jQuery("#re_operation").on("change", (event) => {
	const url = new URL(analysis.dataset.url, window.location.href);
	url.searchParams.set("operation", event.target.value);
	url.searchParams.delete("sortfield");
	url.searchParams.delete("sortorder");
	window.location.href = url.href;
});

start.addEventListener("click", () => analyze());
stop.addEventListener("click", () => {
	stopped = true;
	message.textContent = texts.stopped;
});

document.getElementById("re_search_unknown")?.addEventListener("click", () => {
	const checked = [...document.querySelectorAll("#re_unknown [name='toselect[]']:checked")].map((input) => input.value);
	if (checked.length) analyze(checked.join(","));
});

document.querySelectorAll(".re_checkall").forEach((box) => box.addEventListener("change", () => {
	box.closest("table").querySelectorAll("[name='toselect[]']").forEach((input) => { input.checked = box.checked; });
}));

// Retrouver les SIREN/SIRET : une seule entreprise par tiers
if (analysis.dataset.operation === "find") {
	document.querySelectorAll("[data-thirdparty]").forEach((input) => input.addEventListener("change", () => {
		if (!input.checked) return;
		document.querySelectorAll(`[data-thirdparty="${input.dataset.thirdparty}"]`).forEach((other) => { other.checked = other === input; });
	}));
}

document.querySelectorAll(".re_form").forEach((form) => form.addEventListener("submit", (event) => {
	const count = form.querySelectorAll("[name='toselect[]']:checked").length;
	if (count && !window.confirm(format(form.dataset.confirm, count))) event.preventDefault();
}));

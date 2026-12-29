# CHANGELOG MODULE RECHERCHEENTREPRISE FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## Unreleased

- Security: escape all the data received from the API before displaying it.
- Security: remove tva_check.php, an unused page that let anyone query VIES through the server without being logged in.
- Security: remove the backtopage parameter of the setup pages, used as a link without being checked.
- Choose the letter case of the name and of the address in the setup page. Default is now capitalized words instead of upper case.
- Fix SIREN, SIRET and NAF left empty when the State/Province field is hidden (SOCIETE_DISABLE_STATE) or when no country is selected.
- Fix the state not found when its code is not displayed in the list (MAIN_SHOW_STATE_CODE).
- Fill the VAT number given by the API, the RNA number, the legal form, the workforce and the third-party type, only when these fields are empty.
- Read the dictionaries by code and among active entries only. The workforce and third-party type mappings can be changed in the setup page.
- Use the new NAF 2025 code instead of the former one.
- Fix the address: repetition index (B, T...), special distribution (PO box) and Cedex were lost or duplicated.
- Use the trade name of an establishment when it has no sign.
- Replacing an establishment no longer resets the other fields being edited.
- Rewrite the script filling the third-party card as readable source code (js/rechercheentreprise_form.js).

## 1.0

- Fork of Fetch Annuaires 1.3 by Herm Bru (2026-12-28).
- Rename the module to RechercheEntreprise: folder, classes, constants, language files and paths used by the JavaScript files.
- New module number (173333), publisher and "Modules disQutons" family.
- Declare the conflict with the original Fetch Annuaires module.

# CHANGELOG OF THE ORIGINAL MODULE (FETCH ANNUAIRES)

## 1.3

Fix compatibility with third-party options => replace hook "selectThirdpartyListWhere" with "formObjectOptions"

## 1.2

Fix "Fetch Annuraires => Annuaire introuvable" => use FETCHANNUAIRES_ANNUAIRE_ID instead of wrong variable in modFetchAnnuaires.class.php

## 1.1

Optimization and code cleaning

## 1.0

Initial version

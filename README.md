# Poêle Strauss

<img src="plugin_info/poelestrauss_icon.png" alt="Icône du plugin Poêle Strauss" width="96">

Plugin [Jeedom](https://www.jeedom.com) pour piloter **en local**, sans cloud, un poêle à granulés **Strauss Egra** équipé de son module Wi-Fi Tuya.

**Version 0.5.0** · Jeedom 4.4 ou supérieur · sans dépendance ni démon

> **Plugin spécifique.** Il a été écrit et testé pour un seul appareil : le poêle à granulés Strauss Egra V2 avec l'option Wi-Fi (module Tuya, protocole 3.3). Ce n'est pas un plugin Tuya universel : un autre appareil Tuya sera lu (ses points apparaîtront en « DP n »), mais les noms, les modes et les commandes ne lui correspondront pas.
>
> Projet personnel, sans lien avec Strauss, Tuya ou Jeedom. Piloter un appareil de chauffage se fait sous votre responsabilité.

## Aperçu

Capture réalisée avec le widget du plugin et des données de démonstration.

![Widgets du poêle : en marche avec commandes, en lecture seule, en ECO verrouillé](docs/images/widget.png)

## Ce que fait le plugin

| Point Tuya | Commande Jeedom | Lecture | Action |
|---|---|---|---|
| 1 | Marche | oui | Allumer / Éteindre (double confirmation) |
| 2 | Consigne (18 à 30 °C) | oui | Régler la consigne |
| 3 | Température | oui | — |
| 4 | Mode : Manuel, Temp, Thermostat, Programme hebdomadaire | oui | Choisir le mode |
| 5 | ECO | oui | ECO marche / ECO arrêt |
| 6 | Verrouillage du panneau | oui | Verrouiller / Déverrouiller |
| 101 | Puissance P1 à P5 | oui | Régler la puissance |

Les autres points envoyés par l'appareil sont créés automatiquement en « DP n », masqués. La minuterie, le programme hebdomadaire et la réinitialisation ne sont volontairement pas pilotables.

La consigne sert en mode **Temp**, la puissance en mode **Manuel** : le widget estompe la partie inutile dans le mode en cours.

## Installation

1. Installer le plugin depuis GitHub (ID logique `poelestrauss`), puis l'activer.
2. Récupérer l'**identifiant de l'appareil** et sa **clé locale** (16 caractères), par exemple avec [tinytuya](https://github.com/jasonacox/tinytuya) ou depuis une intégration existante. La clé change si le poêle est ré-appairé dans l'application.
3. Créer un équipement, saisir l'adresse IP, l'identifiant et la clé, cliquer sur **Tester**, puis sauvegarder et cocher **Activer**.
4. Pour piloter : cocher **Autoriser la commande**.

**Une seule connexion à la fois.** Le module Tuya du poêle n'accepte qu'une connexion locale : désactiver toute autre intégration locale (Home Assistant, autre Jeedom...) pendant l'utilisation. L'application Tuya ou Smart Life, qui passe par le cloud, continue de fonctionner.

## Sécurité

- La clé locale est chiffrée dans la base Jeedom ; ni elle ni l'identifiant ne sont envoyés dans la page du widget.
- La commande est désactivée par défaut, et coupée si l'adresse ou l'identifiant change.
- Chaque ordre est relu sur le poêle ; un ordre non confirmé est signalé en erreur et n'est jamais renvoyé automatiquement.
- Allumer et Éteindre demandent une double confirmation dans le widget, puis celle de Jeedom.

## Dépannage

| Problème | Piste |
|---|---|
| « Connexion fermée par l'appareil » | Une autre connexion locale est ouverte (Home Assistant, autre Jeedom) |
| « Réponse indéchiffrable » | Clé locale incorrecte, ou changée après un ré-appairage |
| « Appareil injoignable » | Adresse IP, Wi-Fi du poêle |
| Le mode n'apparaît pas | Le poêle ne l'envoie qu'après un changement : choisir un mode une fois |

## Licence

[GNU AGPL v3](LICENSE).

`desktop/js/poelestrauss.js` est issu du [template de plugin Jeedom](https://github.com/jeedom/plugin-template) et garde sa notice d'origine (GNU GPL v3 ou ultérieure), compatible avec l'AGPL v3.

Protocole Tuya 3.3 réimplémenté d'après la documentation publique de [tinytuya](https://github.com/jasonacox/tinytuya) ; correspondance des points établie à partir de [Tuya Local](https://github.com/make-all/tuya-local) et vérifiée sur le poêle.

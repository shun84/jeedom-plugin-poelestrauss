# Changelog Poêle Strauss

# 0.5.1

- Catégorie du plugin : Confort (la catégorie « heating » n'existe que pour les équipements)

# 0.5.0

- Nouvel ID logique `poelestrauss` (l'ID `tuyalocal` est déjà pris par un plugin du Market) ; nom affiché « Poêle Strauss »

# 0.4.0

- Widget PC et mobile : état, température, consigne (- / +), puissance P1 à P5, ECO, verrouillage, mode, marche/arrêt avec double confirmation

# 0.3.1

- Le point 101 est le niveau de puissance (1 à 5) : commande Puissance, historique conservé, et action Régler la puissance (P1 à P5)
- Curseur de consigne et liste de puissance reliés à leur état après la première lecture
- Point 5 : ECO (vérifié sur le poêle), actions ECO marche / ECO arrêt
- Point 4 (mode, vérifié) : commande Mode et action Choisir le mode (Manuel, Temp, Thermostat, Programme hebdomadaire) ; un ordre est aussi confirmé par la réponse immédiate de l'appareil

# 0.3.0

- Consigne limitée à 18-30 °C (plage officielle Tuya)
- Le point 6 est le verrouillage du panneau (et non un préréglage Eco/Confort) : commandes Verrouillage, Verrouiller et Déverrouiller

# 0.2.0

- Commande, désactivée par défaut : allumer et éteindre (avec confirmation), consigne de 18 à 30 °C, chaque ordre relu sur l'appareil

# 0.1.0

- Lecture locale (protocole 3.3) : marche, consigne, température, préréglage, points inconnus

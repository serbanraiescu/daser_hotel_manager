"""Vendor a focused local icon library from the official lucide-static 1.94.0 tarball."""
import json, sys, tarfile
from pathlib import Path
rows = '''
wifi|Wi-Fi internet wireless|camera
bed-double|Pat dublu cazare dormitor|camera
bed-single|Pat simplu single|camera
bed|Pat dormitor somn|camera
lamp|Lampă lumină iluminat|camera
lamp-desk|Lampă birou lumină|camera
tv|Televizor ecran TV|camera
air-vent|Aer condiționat climatizare ventilație|camera
refrigerator|Minibar frigider băuturi|camera
coffee|Cafea ceai aparat|restaurant
bath|Cadă baie relaxare|spa
shower-head|Duș baie apă|spa
toilet|Toaletă baie WC|camera
soap-dispenser-droplet|Săpun baie igienă|camera
wind|Uscător aer vânt|camera
door-open|Ușă intrare acces|hotel
key-round|Cheie acces cameră|hotel
key-square|Cheie acces seif|hotel
lock-keyhole|Seif siguranță încuietoare|hotel
vault|Seif valori siguranță|camera
shirt|Haine garderobă halat|camera
sofa|Canapea living relaxare|camera
armchair|Fotoliu șezut confort|camera
square-parking|Parcare automobil auto|transport
car|Automobil mașină transport|transport
bus|Autobuz transfer grup|transport
plane|Avion aeroport transfer|transport
bike|Bicicletă ciclism sport|fitness
footprints|Plimbare traseu drumeție|fitness
dumbbell|Fitness sală greutăți sport|fitness
activity|Activitate sport antrenament|fitness
heart-pulse|Cardio puls sănătate sport|fitness
timer|Cronometru antrenament durată|fitness
trophy|Sport competiție trofeu|fitness
mountain|Munte natură drumeție|fitness
trees|Pădure natură verde|fitness
waves|Piscină înot apă swimming pool water|spa
droplets|Apă spa hidratare|spa
flame|Saună căldură temperatură|spa
thermometer|Temperatură încălzire saună|spa
flower-2|Spa masaj relaxare wellness|spa
sparkles|Îngrijire curățenie relaxare|spa
sun|Soare terasă exterior|spa
moon|Noapte odihnă somn|camera
umbrella|Umbrelă exterior terasă|hotel
utensils|Restaurant masă mâncare|restaurant
utensils-crossed|Restaurant bistro servire|restaurant
chef-hat|Bucătărie bucătar gastronomie|restaurant
wine|Vin bar băuturi|restaurant
beer|Bere bar băuturi|restaurant
glass-water|Apă pahar băuturi|restaurant
martini|Cocktail bar băuturi|restaurant
cake|Tort aniversare desert|restaurant
croissant|Mic dejun patiserie|restaurant
salad|Salată vegetarian legume|restaurant
pizza|Pizza mâncare restaurant|restaurant
fish|Pește meniu restaurant|restaurant
apple|Fructe alimentație sănătate|restaurant
leaf|Natură vegetarian eco|restaurant
wheat-off|Fără gluten alimentație|restaurant
milk-off|Fără lactoză alimentație|restaurant
clock|Program orar ore|hotel
calendar-days|Calendar program rezervări|hotel
phone|Telefon recepție contact|hotel
mail|Email poștă contact|hotel
map-pin|Adresă locație hartă|hotel
map|Hartă locație orientare|hotel
building-2|Hotel clădire cazare|hotel
concierge-bell|Recepție asistență servicii|hotel
luggage|Bagaje depozitare călătorie|hotel
briefcase-business|Business afaceri întâlnire|hotel
presentation|Conferință prezentare eveniment|hotel
printer|Imprimantă print business|hotel
monitor|Calculator monitor birou|hotel
plug|Priză energie electricitate|camera
usb|USB încărcare tehnologie|camera
battery-charging|Încărcare baterie electric|transport
accessibility|Accesibilitate mobilitate acces|acces
baby|Bebeluș pătuț familie copil|acces
users|Grup familie persoane|acces
paw-print|Animale companie câine pisică|acces
cigarette-off|Fumat interzis nefumători|acces
volume-x|Liniște zgomot odihnă|acces
shield-check|Siguranță protecție verificat|acces
fire-extinguisher|Stingător incendiu siguranță|acces
badge-info|Informații condiții acces|acces
circle-help|Ajutor întrebare cerere|acces
check|Bifat inclus disponibil|acces
circle-check|Confirmat inclus gratuit|acces
wallet|Plată cost portofel|acces
credit-card|Card plată cost|acces
euro|Monedă tarif cost|acces
clipboard-list|Listă reguli politici|acces
file-text|Document politici condiții|acces
hand-heart|Asistență grijă servicii|hotel
washing-machine|Spălătorie rufe curățare|hotel
fan|Ventilator răcorire aer|camera
snowflake|Răcire climatizare frig|camera
fence|Grădină exterior acces|hotel
sunrise|Dimineață mic dejun|restaurant
sunset|Seară cină program|restaurant
'''
root = Path(__file__).resolve().parents[1] / 'plugins/aquarius-hotel'
target = root / 'assets/lucide'
target.mkdir(parents=True, exist_ok=True)
manifest = {}
missing = []
with tarfile.open(sys.argv[1]) as archive:
    names = set(archive.getnames())
    for row in rows.strip().splitlines():
        name, ro, group = row.split('|')
        filename = 'package/icons/' + name + '.svg'
        if filename not in names:
            missing.append(name)
            continue
        data = archive.extractfile(filename).read()
        (target / (name + '.svg')).write_bytes(data)
        synonyms = {'refrigerator': 'minibar fridge drinks', 'air-vent': 'air conditioning ventilation', 'flame': 'sauna heat', 'flower-2': 'massage wellness spa', 'croissant': 'breakfast pastry', 'vault': 'safe valuables', 'paw-print': 'pets dog cat', 'cigarette-off': 'no smoking', 'volume-x': 'quiet silence', 'concierge-bell': 'reception assistance', 'soap-dispenser-droplet': 'soap hygiene', 'wind': 'hair dryer', 'washing-machine': 'laundry clothes', 'wifi': 'internet wireless', 'square-parking': 'parking car'}
        manifest['lucide-' + name] = {'name': name, 'label': ro.split(' ')[0] if name != 'wifi' else 'Wi-Fi', 'keywords': ro + ' ' + name.replace('-', ' ') + ' ' + synonyms.get(name, ''), 'group': group, 'file': name + '.svg'}
    (target / 'LICENSE.txt').write_bytes(archive.extractfile('package/LICENSE').read())
    (target / 'SOURCE.txt').write_text('lucide-static 1.94.0\nhttps://www.npmjs.com/package/lucide-static\nhttps://lucide.dev\nISC and Feather-derived license notices: LICENSE.txt\n', encoding='utf-8')
(root / 'data/icons.json').write_text(json.dumps(manifest, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
print(str(len(manifest)) + ' local Lucide icons; unavailable names: ' + ', '.join(missing))

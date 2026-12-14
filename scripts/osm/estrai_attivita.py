"""
Estrae le attività di una regione dal file gratuito di OpenStreetMap (.osm.pbf) — piano di Max del 14/12/2026, fase 4.

Uso (sul PC, una volta per regione; servono `pip install osmium shapely`):
    python -X utf8 scripts/osm/estrai_attivita.py basilicata-latest.osm.pbf database/data/osm/basilicata.jsonl.gz

Il file .pbf si scarica da https://download.openstreetmap.fr/extracts/europe/italy/ (gratis) e NON va nel repo:
nel repo va solo il risultato, piccolo (una riga per attività: comune + i tag che servono).
Poi sul server: php artisan ricerca:importa database/data/osm/basilicata.jsonl.gz

Tiene solo le attività con un nome (negozi, artigiani, uffici, salute, ristoranti, alloggi, svago) e scarta
quelle che la mappa segna come chiuse (disused/abandoned/vacant). Il comune si trova dai confini comunali
(admin_level=8) della stessa mappa; se manca, dal tag addr:city.
"""
import gzip
import json
import sys

import osmium
from shapely import wkb
from shapely.strtree import STRtree
from shapely.geometry import Point

GRUPPI = ('shop', 'amenity', 'craft', 'office', 'healthcare', 'tourism', 'leisure')
# amenity che non sono attività (panchine, parcheggi, fontane…)
AMENITY_NO = {'bench', 'parking', 'parking_space', 'parking_entrance', 'drinking_water', 'fountain', 'waste_basket', 'waste_disposal',
              'recycling', 'toilets', 'shelter', 'bicycle_parking', 'motorcycle_parking', 'telephone', 'post_box', 'vending_machine',
              'grave_yard', 'place_of_worship', 'hunting_stand', 'bbq', 'clock', 'water_point', 'watering_place', 'loading_dock',
              'atm', 'charging_station', 'compressed_air', 'letter_box', 'fire_station', 'police', 'townhall', 'courthouse', 'prison'}
LEISURE_NO = {'park', 'playground', 'pitch', 'garden', 'nature_reserve', 'picnic_table', 'track', 'common', 'swimming_area', 'slipway', 'firepit'}
TOURISM_NO = {'information', 'viewpoint', 'artwork', 'attraction', 'picnic_site', 'yes'}
TAG_UTILI = ('name', 'addr:street', 'addr:housenumber', 'addr:city', 'phone', 'contact:phone', 'website', 'contact:website',
             'email', 'contact:email', 'contact:facebook', 'contact:instagram', 'cuisine', 'opening_hours') + GRUPPI
wkbf = osmium.geom.WKBFactory()


def e_attivita(t):
    if not t.get('name'):
        return False
    if any(k.startswith(('disused:', 'abandoned:', 'was:')) for k in t) or t.get('shop') == 'vacant' or t.get('opening_hours') == 'closed':
        return False
    for g in GRUPPI:
        v = t.get(g)
        if not v:
            continue
        if g == 'amenity' and v in AMENITY_NO:
            continue
        if g == 'leisure' and v in LEISURE_NO:
            continue
        if g == 'tourism' and v in TOURISM_NO:
            continue
        return True
    return False


class Comuni(osmium.SimpleHandler):
    """1° giro: i confini dei comuni."""

    def __init__(self):
        super().__init__()
        self.nomi, self.forme = [], []

    def area(self, a):
        if a.tags.get('boundary') == 'administrative' and a.tags.get('admin_level') == '8' and a.tags.get('name'):
            try:
                self.forme.append(wkb.loads(wkbf.create_multipolygon(a), hex=True))
                self.nomi.append(a.tags['name'])
            except Exception:
                pass


class Attivita(osmium.SimpleHandler):
    """2° giro: le attività, con il loro punto."""

    def __init__(self):
        super().__init__()
        self.righe = []

    def _salva(self, tipo, oid, t, lat, lon):
        self.righe.append({'type': tipo, 'id': oid, 'lat': round(lat, 7), 'lon': round(lon, 7),
                           'tags': {k: t[k] for k in TAG_UTILI if k in t}})

    def node(self, n):
        t = dict(n.tags)
        if e_attivita(t) and n.location.valid():
            self._salva('node', n.id, t, n.location.lat, n.location.lon)

    def area(self, a):
        t = dict(a.tags)
        if e_attivita(t):
            try:
                c = wkb.loads(wkbf.create_multipolygon(a), hex=True).representative_point()
                self._salva('way' if a.from_way() else 'relation', a.orig_id(), t, c.y, c.x)
            except Exception:
                pass


def main(pbf, uscita):
    c = Comuni()
    c.apply_file(pbf, locations=True)
    albero = STRtree(c.forme)
    print(f'comuni: {len(c.nomi)}')

    a = Attivita()
    a.apply_file(pbf, locations=True)
    senza, per = 0, {}
    with gzip.open(uscita, 'wt', encoding='utf-8') as f:
        for r in a.righe:
            p = Point(r['lon'], r['lat'])
            comune = next((c.nomi[i] for i in albero.query(p) if c.forme[i].contains(p)), None) or r['tags'].get('addr:city')
            if not comune:
                senza += 1
                continue
            per[comune] = per.get(comune, 0) + 1
            f.write(json.dumps({'comune': comune, 'el': r}, ensure_ascii=False, separators=(',', ':')) + '\n')
    print(f'attività: {len(a.righe) - senza} in {len(per)} comuni (senza comune: {senza})')
    for nome, n in sorted(per.items(), key=lambda x: -x[1])[:15]:
        print(f'  {nome}: {n}')


if __name__ == '__main__':
    main(sys.argv[1], sys.argv[2])

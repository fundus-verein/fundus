"""Dienst des Bank-Containers (Fachkonzept 10.7, 8.12.2026).

Wartet auf Anforderungen von Fundus im Austauschordner und holt dann die Kontoumsätze mit AqBanking (FinTS, PIN/TAN) als
camt von der Bank. Gegenstück in Fundus: App\\Kassenbuch\\Bankabruf. Austausch nur über Dateien in /austausch:

    bank.lebt          berührt dieser Dienst alle 10 Sekunden (Herzschlag)
    anforderung.json   legt Fundus hin: {"tage": 14, "anlass": "…", "ibans": ["DE…"]}; dieser Dienst nimmt sie weg und
                       ruft NUR die Konten mit diesen IBANs ab (die Geldkonten in Fundus). Weitere Konten desselben
                       Bankzugangs (etwa ein privates) fragt er gar nicht erst ab (8.12.2026).
    status.json        schreibt dieser Dienst: zustand (bereit, laeuft, freigabe, fertig, fehler, nicht eingerichtet)
    eingang/*.xml      die camt-Dokumente der Bank, unverändert; Fundus liest sie ein und löscht sie

Die Original-camt der Bank steht nur im Nachrichtenprotokoll von AqBanking: Sein Export kann Umsätze nicht wieder als camt
schreiben (nur Überweisungen), und Rückgabegründe und Entgelte gingen dabei verloren. FinTS überträgt Binärdaten als
@<Länge>@<Bytes>; die Antwort HICAZ enthält je Buchungstag ein camt.052 in so einem Feld. Das Protokoll enthält auch die
PIN und wird darum nach jedem Konto gelöscht, auch bei einem Fehler.
"""

import datetime
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time

AUSTAUSCH = '/austausch'
DATEN = '/daten'
AQ_DIR = os.environ.get('AQ_DIR', '/daten/aqbanking')
PINDATEI = os.path.join(DATEN, 'pin')
OHNE_CAMT = os.path.join(DATEN, 'ohne-camt')
TAKT_SEKUNDEN = 10
# Kontoarten, für die Sparkassen keinen camt-Abruf erlauben (Festgeld „moneymarket“, Machbarkeitstest 8.12.2026)
OHNE_UMSAETZE = ('moneymarket', 'savings', 'creditcard', 'depot', 'loan')


def jetzt():
    return datetime.datetime.now().astimezone().isoformat(timespec='seconds')


def schreiben(name, daten):
    """Erst in eine Nebendatei, dann umbenennen: Fundus liest nie eine halb geschriebene Datei."""
    ziel = os.path.join(AUSTAUSCH, name)
    with open(ziel + '.neu', 'w', encoding='utf-8') as f:
        json.dump(daten, f, ensure_ascii=False)
    os.replace(ziel + '.neu', ziel)


def status(zustand, meldung='', **weiteres):
    schreiben('status.json', {'zustand': zustand, 'meldung': meldung, **weiteres})


def herzschlag():
    pfad = os.path.join(AUSTAUSCH, 'bank.lebt')
    with open(pfad, 'a'):
        os.utime(pfad, None)


def protokolle_loeschen():
    for wurzel, ordner, _ in os.walk(AQ_DIR):
        for name in list(ordner):
            if name == 'logs':
                shutil.rmtree(os.path.join(wurzel, name), ignore_errors=True)
                ordner.remove(name)


def protokolle():
    dateien = []
    for wurzel, _, namen in os.walk(AQ_DIR):
        if os.sep + 'logs' in wurzel:
            dateien += [os.path.join(wurzel, n) for n in namen]
    return dateien


def camt_auslesen(dateien):
    """Alle camt-Dokumente aus den FinTS-Nachrichten, ohne Doppelte, in der Reihenfolge des Protokolls."""
    gefunden = []
    for pfad in sorted(dateien):
        with open(pfad, 'rb') as f:
            daten = f.read()
        for treffer in re.finditer(rb'@(\d+)@', daten):
            stueck = daten[treffer.end():treffer.end() + int(treffer.group(1))]
            if stueck.lstrip().startswith(b'<?xml') and b'camt.05' in stueck[:2000] and stueck not in gefunden:
                gefunden.append(stueck)
    return gefunden


def deutsche_iban(blz, kontonummer):
    """IBAN aus Bankleitzahl und Kontonummer, falls die Bank keine SEPA-Angaben geliefert hat (Prüfziffer nach ISO 13616)."""
    if not (len(blz) == 8 and blz.isdigit() and kontonummer.isdigit() and len(kontonummer) <= 10):
        return ''
    bban = blz + kontonummer.zfill(10)
    pruefziffer = 98 - int(bban + '131400') % 97
    return 'DE%02d%s' % (pruefziffer, bban)


def konten():
    """Konten aus AqBanking: (eindeutige Nummer, Anzeige „…690“, Kontoart, IBAN).

    aqbanking-cli listaccs schreibt je Konto eine Zeile mit Tabulatoren:
    Account, Bankleitzahl, Kontonummer, BIC, IBAN, eindeutige Nummer, Kontoart (die erste Zeile sind die Überschriften).
    """
    ausgabe = subprocess.run(['aqbanking-cli', '-D', AQ_DIR, 'listaccs'],
                             capture_output=True, text=True, check=False).stdout
    liste = []
    for zeile in ausgabe.splitlines():
        teile = zeile.split('\t')
        if len(teile) < 7 or teile[0] != 'Account' or not teile[5].isdigit():
            continue
        kontonummer, iban, nummer, art = teile[2], teile[4].replace(' ', '').upper(), teile[5], teile[6].lower()
        iban = iban or deutsche_iban(teile[1], kontonummer)
        liste.append((nummer, '…' + (iban or kontonummer)[-3:], art, iban))
    return liste


def ohne_camt():
    try:
        with open(OHNE_CAMT, encoding='utf-8') as f:
            return set(f.read().split())
    except FileNotFoundError:
        return set()


def ein_konto(nummer, anzeige, tage, stempel, ergebnisse):
    """Ein Konto abrufen. Gibt (Ergebnis, Meldung) zurück; die camt-Dateien liegen danach in eingang/."""
    von = (datetime.date.today() - datetime.timedelta(days=tage)).strftime('%Y%m%d')
    protokolle_loeschen()
    zeilen = []
    try:
        with subprocess.Popen(['aqbanking-cli', '-D', AQ_DIR, '-P', PINDATEI, '-n', '-A', 'request', '--transactions',
                               '--aid=' + nummer, '--fromdate=' + von, '-c', os.path.join(tempfile.gettempdir(), 'kontext')],
                              stdout=subprocess.PIPE, stderr=subprocess.STDOUT, stdin=subprocess.DEVNULL, text=True,
                              errors='replace') as prozess:
            for zeile in prozess.stdout:
                zeile = zeile.rstrip()
                zeilen.append(zeile)
                # 3955/3956: Die Bank verlangt eine Freigabe über einen anderen Kanal (pushTAN ohne Codeeingabe)
                if re.search(r'HBCI: 395[56]|[Dd]ecoupled|Freigabe', zeile):
                    status('freigabe', 'Bitte den Abruf in der TAN-App der Bank freigeben.', beginn=stempel['beginn'],
                           konten=ergebnisse)
            rueckgabe = prozess.wait()
        print('\n'.join(z for z in zeilen if z.startswith('HBCI:')), flush=True)
        if any('HBCI: 9370' in z for z in zeilen):
            # Keine Berechtigung für den camt-Abruf auf diesem Konto (z. B. Festgeld): künftig überspringen
            with open(OHNE_CAMT, 'a', encoding='utf-8') as f:
                f.write(nummer + '\n')
            return 'übersprungen', 'Die Bank erlaubt für dieses Konto keinen Umsatzabruf.'
        dokumente = camt_auslesen(protokolle())
    finally:
        protokolle_loeschen()
    fehler = [z[len('HBCI: '):] for z in zeilen if re.match(r'HBCI: 9\d{3}', z)]
    if rueckgabe != 0 and not dokumente:
        return 'fehler', (fehler[0] if fehler else 'AqBanking endete mit Fehler ' + str(rueckgabe) + '.')
    for i, xml in enumerate(dokumente, 1):
        name = '%s-%s-%02d.xml' % (stempel['datei'], anzeige.lstrip('…'), i)
        ziel = os.path.join(AUSTAUSCH, 'eingang', name)
        with open(ziel + '.neu', 'wb') as f:
            f.write(xml)
        os.replace(ziel + '.neu', ziel)
    return 'ok', '%d Tagesbericht(e)' % len(dokumente)


def abrufen(anforderung):
    tage = max(1, min(90, int(anforderung.get('tage') or 14)))
    stempel = {'beginn': jetzt(), 'datei': datetime.datetime.now().strftime('%Y%m%d-%H%M%S')}
    print('Abruf (%s), %d Tage' % (anforderung.get('anlass', '?'), tage), flush=True)
    ergebnisse = []
    status('laeuft', 'Abruf läuft.', beginn=stempel['beginn'], konten=ergebnisse)
    gesperrt = ohne_camt()
    erlaubt = {str(i).replace(' ', '').upper() for i in anforderung.get('ibans') or []}
    if not erlaubt:
        status('fehler', 'Fundus hat kein Geldkonto mit IBAN genannt; abgerufen wird nichts.', beginn=stempel['beginn'],
               ende=jetzt(), konten=[])
        return
    for nummer, anzeige, art, iban in konten():
        # Nur Konten, die Fundus als Geldkonto kennt; andere Konten des Zugangs werden nie abgefragt
        if iban not in erlaubt or nummer in gesperrt or art in OHNE_UMSAETZE:
            continue
        try:
            ergebnis, meldung = ein_konto(nummer, anzeige, tage, stempel, ergebnisse)
        except Exception as e:  # ein Konto darf die anderen nie aufhalten
            ergebnis, meldung = 'fehler', str(e)
        print('Konto %s: %s %s' % (anzeige, ergebnis, meldung), flush=True)
        ergebnisse.append({'konto': anzeige, 'ergebnis': ergebnis, 'meldung': meldung})
        status('laeuft', 'Abruf läuft.', beginn=stempel['beginn'], konten=ergebnisse)
    abgerufen = [k for k in ergebnisse if k['ergebnis'] == 'ok']
    if not ergebnisse:
        status('fehler', 'Kein Konto des Bankzugangs passt zu einem Geldkonto in Fundus (IBAN). Geldkonten prüfen oder Zugang neu einrichten.', beginn=stempel['beginn'], ende=jetzt(), konten=[])
    elif not abgerufen and any(k['ergebnis'] == 'fehler' for k in ergebnisse):
        status('fehler', 'Der Abruf ist gescheitert.', beginn=stempel['beginn'], ende=jetzt(), konten=ergebnisse)
    else:
        status('fertig', '', beginn=stempel['beginn'], ende=jetzt(), konten=ergebnisse)


def anforderung_nehmen():
    pfad = os.path.join(AUSTAUSCH, 'anforderung.json')
    if not os.path.exists(pfad):
        return None
    try:
        with open(pfad, encoding='utf-8') as f:
            daten = json.load(f)
    except (OSError, ValueError):
        daten = {}
    os.remove(pfad)
    return daten if isinstance(daten, dict) else {}


def main():
    os.makedirs(os.path.join(AUSTAUSCH, 'eingang'), exist_ok=True)
    print('Bankabruf bereit, AqBanking ' + subprocess.run(['aqbanking-cli', 'versions'], capture_output=True, text=True,
                                                          check=False).stdout.split('AqBanking    :')[-1].strip(), flush=True)
    while True:
        herzschlag()
        eingerichtet = os.path.exists(os.path.join(DATEN, 'kennung')) and os.path.exists(PINDATEI)
        anforderung = anforderung_nehmen()
        if anforderung is not None:
            if eingerichtet:
                abrufen(anforderung)
            else:
                status('nicht eingerichtet', 'Der Bankzugang ist noch nicht eingerichtet: im Serverordner ./fundus bank einrichten',
                       ende=jetzt(), konten=[])
        elif not os.path.exists(os.path.join(AUSTAUSCH, 'status.json')):
            status('bereit' if eingerichtet else 'nicht eingerichtet', '', konten=[])
        time.sleep(TAKT_SEKUNDEN)


if __name__ == '__main__':
    try:
        main()
    except KeyboardInterrupt:
        sys.exit(0)

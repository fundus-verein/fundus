<?php

declare(strict_types=1);

namespace App\Zugang;

/**
 * Die Rechte der Rechtematrix (Fachkonzept 4.3). Spiegelt die Tabelle `recht`.
 *
 * Der Code fragt immer nach einem Recht, nie nach einer Rolle:
 *
 *     Gate::allows(Recht::KassenbuchBuchen->value)
 *
 * Welche Rolle welches Recht hat, steht als Daten in `rolle_recht` (mit "gilt ab").
 */
enum Recht: string
{
    case MitgliederSehen = 'mitglieder_sehen';
    case MitgliedAendern = 'mitglied_aendern';
    case AufnahmeFreigeben = 'aufnahme_freigeben';
    case BankdatenSehen = 'bankdaten_sehen';
    case BankverbindungMitgliedAendern = 'bankverbindung_mitglied_aendern';
    case FinanzenSummenSehen = 'finanzen_summen_sehen';
    case KassenbuchEinzelnSehen = 'kassenbuch_einzeln_sehen';
    case KassenbuchBuchen = 'kassenbuch_buchen';
    case LastschriftSehen = 'lastschrift_sehen';
    case LastschriftErstellen = 'lastschrift_erstellen';
    case LastschriftFreigeben = 'lastschrift_freigeben';
    case AuslagenFreigeben = 'auslagen_freigeben';
    case KleinfoerderungEntscheiden = 'kleinfoerderung_entscheiden';
    case GeschaeftsjahrAbschliessen = 'geschaeftsjahr_abschliessen';
    case BankverbindungVereinAendern = 'bankverbindung_verein_aendern';
    case AntraegeSehen = 'antraege_sehen';
    case Abstimmen = 'abstimmen';
    case BeschluesseSehen = 'beschluesse_sehen';
    case Rundmail = 'rundmail';
    case ProtokollSehen = 'protokoll_sehen';
    case LoeschlisteFreigeben = 'loeschliste_freigeben';
    case DatenschutzanfrageBearbeiten = 'datenschutzanfrage_bearbeiten';
    case KomplettExport = 'komplett_export';
    case VereinsparameterAendern = 'vereinsparameter_aendern';
    case BenutzerVerwalten = 'benutzer_verwalten';
    // Neue Rechte stehen hinten: die Reihenfolge folgt recht.reihenfolge (RechtematrixTest)
    case DokumenteBearbeiten = 'dokumente_bearbeiten';
    case EigenbelegBestaetigen = 'eigenbeleg_bestaetigen';
    case GremienPflegen = 'gremien_pflegen';
    // Migration 2026_11_22_120100 läuft vor dem Inventar (2026_11_23_*), darum hier
    case AntraegeBearbeiten = 'antraege_bearbeiten';
    case InventarSehen = 'inventar_sehen';
    case InventarPflegen = 'inventar_pflegen';
    case VeranstaltungenPlanen = 'veranstaltungen_planen';
    case MerkmaleGruppenDefinieren = 'merkmale_gruppen_definieren';
    case ProjektePflegen = 'projekte_pflegen';
    case AusbuchungFreigeben = 'ausbuchung_freigeben';
    case EinrichtungAbnehmen = 'einrichtung_abnehmen';
    case NachkontrolleSehen = 'nachkontrolle_sehen';
    case JahresberichtErstellen = 'jahresbericht_erstellen';
    case RuecklagenPflegen = 'ruecklagen_pflegen';
    case NachrichtSchreiben = 'nachricht_schreiben';
    /** Eigenes Recht seit 22.12.2026: Die Kassenprüfung sieht die Mitgliederliste, aber kein Geburtsdatum */
    case GeburtsdatumSehen = 'geburtsdatum_sehen';
}

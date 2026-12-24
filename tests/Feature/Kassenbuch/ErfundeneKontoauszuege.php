<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Kassenbuch\Betrag;

/**
 * Erfundene camt.053- und camt.052-Dateien für Tests. Die IBANs sind die bekannten Beispiel-IBANs aus
 * Dokumentationen, keine echten Vereinskonten.
 */
trait ErfundeneKontoauszuege
{
    private const string VEREIN_IBAN = 'DE02120300000000202051';

    private const string MITGLIED_IBAN = 'DE02500105170137075030';

    /**
     * @param  list<array{tag: string, betrag: string, name?: string, iban?: string, zweck?: string, ref?: string, status?: string, zahlungen?: int, rueck?: bool, e2e?: string, grund?: string, gebuehr?: string, original?: string}>  $posten
     *                                                                                                                                                                                                                                           betrag mit Vorzeichen; bei version 8 Status als <Sts><Cd> und Namen unter <Pty>
     */
    private static function camt053(array $posten, string $anfang = '100.00', ?string $ende = null, string $iban = self::VEREIN_IBAN, int $version = 2, string $kennung = 'AUSZUG-1', bool $bericht = false): string
    {
        $endeCent = Betrag::cent($anfang);
        $tage = [];
        $eintraege = '';
        foreach ($posten as $p) {
            $status = $p['status'] ?? 'BOOK';
            if ($status === 'BOOK') {
                $endeCent += Betrag::cent($p['betrag']);
            }
            $tage[] = $p['tag'];
            $eintraege .= self::eintrag($p, $status, $version);
        }
        $ende ??= Betrag::euro($endeCent);
        sort($tage);
        $von = $tage[0] ?? '2027-02-01';
        $bis = end($tage) ?: $von;
        $saldo = fn (string $art, string $betrag): string => '<Bal><Tp><CdOrPrtry><Cd>'.$art.'</Cd></CdOrPrtry></Tp>'
            .'<Amt Ccy="EUR">'.ltrim($betrag, '-').'</Amt><CdtDbtInd>'.(str_starts_with($betrag, '-') ? 'DBIT' : 'CRDT').'</CdtDbtInd>'
            .'<Dt><Dt>'.$von.'</Dt></Dt></Bal>';
        // camt.052 (Umsatzbericht): gleicher Aufbau, andere Namen, oft nur ein Zwischensaldo (ITBD)
        $ns = sprintf('urn:iso:std:iso:20022:tech:xsd:camt.%s.001.%02d', $bericht ? '052' : '053', $version);
        [$wurzel, $block] = $bericht ? ['BkToCstmrAcctRpt', 'Rpt'] : ['BkToCstmrStmt', 'Stmt'];
        $schluss = $bericht ? $saldo('ITBD', $ende) : $saldo('CLBD', $ende);

        return <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <Document xmlns="{$ns}">
              <{$wurzel}>
                <GrpHdr><MsgId>TEST</MsgId><CreDtTm>{$bis}T20:00:00</CreDtTm></GrpHdr>
                <{$block}>
                  <Id>{$kennung}</Id>
                  <ElctrncSeqNb>7</ElctrncSeqNb>
                  <FrToDt><FrDtTm>{$von}T00:00:00</FrDtTm><ToDtTm>{$bis}T23:59:59</ToDtTm></FrToDt>
                  <Acct><Id><IBAN>{$iban}</IBAN></Id><Ccy>EUR</Ccy></Acct>
                  {$saldo('PRCD', $anfang)}
                  {$schluss}
                  {$eintraege}
                </{$block}>
              </{$wurzel}>
            </Document>
            XML;
    }

    /** @param  array{tag: string, betrag: string, name?: string, iban?: string, zweck?: string, ref?: string, zahlungen?: int, rueck?: bool, e2e?: string, grund?: string, gebuehr?: string, original?: string}  $p */
    private static function eintrag(array $p, string $status, int $version): string
    {
        $abgang = str_starts_with($p['betrag'], '-');
        $betrag = ltrim($p['betrag'], '-');
        $sts = $version >= 8 ? "<Sts><Cd>{$status}</Cd></Sts>" : "<Sts>{$status}</Sts>";
        $ref = isset($p['ref']) ? "<AcctSvcrRef>{$p['ref']}</AcctSvcrRef>" : '';
        $name = fn (string $n): string => $version >= 8 ? "<Pty><Nm>{$n}</Nm></Pty>" : "<Nm>{$n}</Nm>";
        // Die Gegenpartei steht als Zahler (bei Eingang) bzw. Empfänger (bei Ausgang), wir auf der anderen
        // Seite. Bei einer Rücklastschrift behält die Bank die Rollen der Lastschrift: Mitglied = Zahler.
        $andere = ($abgang xor ($p['rueck'] ?? false)) ? 'Cdtr' : 'Dbtr';
        $wir = $andere === 'Cdtr' ? 'Dbtr' : 'Cdtr';
        $tx = '';
        for ($i = 0; $i < ($p['zahlungen'] ?? 1); $i++) {
            $tx .= '<TxDtls><Refs><EndToEndId>'.($p['e2e'] ?? 'NOTPROVIDED').'</EndToEndId></Refs><RltdPties>'
                .(isset($p['name']) ? "<{$andere}>".$name($p['name'])."</{$andere}>" : '')
                .(isset($p['iban']) ? "<{$andere}Acct><Id><IBAN>{$p['iban']}</IBAN></Id></{$andere}Acct>" : '')
                ."<{$wir}>".$name('Förderverein Test')."</{$wir}><{$wir}Acct><Id><IBAN>".self::VEREIN_IBAN."</IBAN></Id></{$wir}Acct>"
                .'</RltdPties>'
                .(isset($p['zweck']) ? "<RmtInf><Ustrd>{$p['zweck']}</Ustrd></RmtInf>" : '')
                .(isset($p['grund']) ? "<RtrInf><Rsn><Cd>{$p['grund']}</Cd></Rsn></RtrInf>" : '')
                .(isset($p['original']) ? "<AmtDtls><InstdAmt><Amt Ccy=\"EUR\">{$p['original']}</Amt></InstdAmt></AmtDtls>" : '')
                .(isset($p['gebuehr']) ? "<Chrgs><Rcrd><Amt Ccy=\"EUR\">{$p['gebuehr']}</Amt><CdtDbtInd>DBIT</CdtDbtInd></Rcrd></Chrgs>" : '')
                .'</TxDtls>';
        }

        return "<Ntry>{$ref}<Amt Ccy=\"EUR\">{$betrag}</Amt><CdtDbtInd>".($abgang ? 'DBIT' : 'CRDT')."</CdtDbtInd>{$sts}"
            ."<BookgDt><Dt>{$p['tag']}</Dt></BookgDt><ValDt><Dt>{$p['tag']}</Dt></ValDt>"
            .'<AddtlNtryInf>'.(($p['zahlungen'] ?? 1) > 1 ? 'SAMMEL-GUTSCHRIFT' : 'GUTSCHRIFT').'</AddtlNtryInf>'
            ."<NtryDtls>{$tx}</NtryDtls></Ntry>";
    }
}

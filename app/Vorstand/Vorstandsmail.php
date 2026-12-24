<?php

declare(strict_types=1);

namespace App\Vorstand;

use App\Kommunikation\Systemnachricht;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Wer zum Vorstand gehört und Benachrichtigungen an ihn (Fachkonzept 12.2): nur ein Hinweis mit Link, nie der Inhalt, weil die
 * Mail in einem fremden Postfach liegt. Themen, Aufgaben und Sitzungen sieht, wer abstimmt oder Gremien pflegt; die Kassenprüfung nicht.
 */
final class Vorstandsmail
{
    public function __construct(private readonly Systemnachricht $mail, private readonly Vereinsparameter $parameter) {}

    public static function darf(): bool
    {
        return Gate::allows(Recht::Abstimmen->value) || Gate::allows(Recht::GremienPflegen->value);
    }

    public static function pruefen(): void
    {
        if (! self::darf()) {
            throw new \DomainException('Das ist dem Vorstand vorbehalten.');
        }
    }

    /** @return array<int, string> Konten des Vorstands heute */
    public static function konten(): array
    {
        return DB::table('users as u')->join('rolle_zuweisung as z', 'z.user_id', '=', 'u.id')->join('rolle_recht as r', 'r.rolle', '=', 'z.rolle')
            ->where('z.status', 'aktiv')->whereRaw('z.gueltig @> ?::date', [now()->toDateString()])->whereRaw('r.gueltig @> ?::date', [now()->toDateString()])->whereIn('r.recht', [Recht::Abstimmen->value, Recht::GremienPflegen->value])
            ->where(fn ($q) => $q->whereNull('u.gesperrt_ab')->orWhere('u.gesperrt_ab', '>', now()))->orderBy('u.name')->distinct()->pluck('u.name', 'u.id')->all();
    }

    /** @param  list<int>  $userIds */
    public function hinweis(array $userIds, string $betreff, string $satz, string $link): void
    {
        if ($this->parameter->wert('vorstand.benachrichtigungen', now()->toDateString()) !== true) {
            return;
        }
        foreach (DB::table('users')->whereIn('id', array_diff($userIds, [(int) Auth::id()]))->whereNotNull('email')->pluck('email') as $email) {
            $this->mail->senden((string) $email, $betreff, 'mail.vorstandshinweis', ['satz' => $satz, 'link' => $link]);
        }
    }
}

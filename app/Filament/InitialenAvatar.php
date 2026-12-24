<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

/**
 * Avatar aus den Initialen, direkt im Browser gezeichnet (SVG als data:-Adresse).
 *
 * Filament holt das Bild sonst von ui-avatars.com und schickt dabei den Namen der angemeldeten
 * Person an einen fremden Dienst. Das wäre eine Übermittlung personenbezogener Daten ohne
 * Grundlage (Art. 6, 44 ff. DSGVO); Fundus lädt nichts von fremden Servern nach.
 */
final class InitialenAvatar implements AvatarProvider
{
    public function get(Model $record): string
    {
        $name = trim((string) Filament::getNameForDefaultAvatar($record));
        $teile = preg_split('/\s+/u', $name) ?: [];
        $initialen = mb_strtoupper(implode('', array_map(
            fn (string $teil): string => mb_substr($teil, 0, 1),
            array_slice(array_filter($teile), 0, 2),
        ))) ?: '?';

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            .'<rect width="64" height="64" fill="#0f766e"/>'
            .'<text x="32" y="41" font-family="Inter, sans-serif" font-size="26" fill="#fff" text-anchor="middle">'
            .htmlspecialchars($initialen, ENT_XML1).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}

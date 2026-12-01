<?php

namespace App\Modules\Leads\Application\Services;

/**
 * Provenance vocabulary of contacts (LeadScope 2.0, phase 3), shared with Compliance's contactability matrix:
 * recipient type (subject_type) of an address and origin of a source.
 */
final class ContactClassifier
{
    /** Role mailboxes of a company (not a named person). */
    public const GENERIC_LOCAL_PARTS = [
        'info', 'informacion', 'informaciones', 'contacto', 'contact', 'contactos', 'hola', 'hello', 'ventas', 'sales', 'comercial',
        'admin', 'administracion', 'gerencia', 'atencion', 'atencionalcliente', 'clientes', 'servicio', 'soporte', 'support', 'office',
        'oficina', 'recepcion', 'reservas', 'pedidos', 'marketing', 'rrhh', 'empleos', 'consultas', 'mail', 'email', 'general', 'secretaria',
        'informazioni', 'contatti', 'ufficio',
    ];

    public const FREE_MAIL_DOMAINS = [
        'gmail.com', 'googlemail.com', 'hotmail.com', 'hotmail.es', 'outlook.com', 'outlook.es', 'live.com', 'yahoo.com', 'yahoo.es', 'icloud.com',
        'aol.com', 'protonmail.com', 'proton.me', 'gmx.com', 'msn.com', 'libero.it',
    ];

    public const ORIGINS = ['published_official', 'provider_authorized', 'manual', 'inbound', 'inferred'];

    public const SUBJECT_TYPES = ['generic_corporate', 'role_based', 'named_professional', 'personal'];

    /** generic_corporate | named_professional | personal; 'any' when not an address. */
    public static function emailSubjectType(?string $email): string
    {
        $email = strtolower(trim((string) $email));
        if (! str_contains($email, '@')) {
            return 'any';
        }
        [$local, $domain] = explode('@', $email, 2);
        if (in_array($domain, self::FREE_MAIL_DOMAINS, true)) {
            return 'personal';
        }
        $local = preg_replace('/[^a-z]/', '', $local) ?? $local;

        return in_array($local, self::GENERIC_LOCAL_PARTS, true) ? 'generic_corporate' : 'named_professional';
    }

    /** Origin of a contact from its free-text source ("website — https://…", "manual", "google_places"…). */
    public static function origin(?string $source): string
    {
        $source = strtolower(trim((string) $source));

        return match (true) {
            $source === '' => 'any',
            str_starts_with($source, 'website'), str_starts_with($source, 'registry') => 'published_official',
            str_starts_with($source, 'manual') => 'manual',
            str_starts_with($source, 'inbound'), str_starts_with($source, 'form') => 'inbound',
            str_starts_with($source, 'inferred') => 'inferred',
            default => 'provider_authorized',
        };
    }
}

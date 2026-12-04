<?php

namespace Modules\Core\Application\Notification;

/**
 * Template WhatsApp yang sudah disetujui Meta + nilai parameternya ({{1}}, {{2}}, … berurutan). PRD-010 DM-16.
 */
final readonly class WhatsAppTemplate
{
    /**
     * @param  list<string>  $parameters
     */
    public function __construct(
        public string $name,
        public array $parameters,
    ) {}
}

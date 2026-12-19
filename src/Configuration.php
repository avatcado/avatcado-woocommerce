<?php

declare(strict_types=1);

namespace Avatcado\WooCommerce;

final readonly class Configuration
{
    public bool $enabled;
    public bool $remote;
    public bool $required;
    private bool $blockNegative;

    public function __construct(mixed $saved)
    {
        $options = is_array($saved) ? $saved : [];
        $this->remote = ($options['mode'] ?? null) === 'remote';
        $this->enabled = $this->remote || ($options['mode'] ?? null) === 'local';
        $this->required = $this->enabled && ($options['required'] ?? null) === 'yes';
        $this->blockNegative = $this->remote && ($options['negative'] ?? null) === 'block';
    }

    public function blocks(Outcome $result): bool
    {
        return match ($result) {
            Outcome::Absent => $this->required,
            Outcome::Malformed => $this->enabled,
            Outcome::Negative => $this->blockNegative,
            default => false,
        };
    }
}

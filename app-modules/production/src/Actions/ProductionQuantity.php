<?php

namespace Modules\Production\Actions;

enum ProductionQuantity: string
{
    case Actual = 'actual';
    case Estimate = 'estimate';

    public function column(): string
    {
        return match ($this) {
            self::Actual => 'produced_boxes',
            self::Estimate => 'estimated_boxes',
        };
    }

    public function workflow(): string
    {
        return match ($this) {
            self::Actual => 'production',
            self::Estimate => 'estimate',
        };
    }
}

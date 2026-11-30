<?php

namespace App\Support\Analytics\Summaries;

use App\Models\Upload;

/**
 * SignatureSummary
 *
 * A signature pad: how many signed (each drawing kept in storage, "upload:{hash}"). The drawings are never sent to the
 * page.
 */
class SignatureSummary extends Summary
{
    /** {@inheritDoc} */
    protected function collect(mixed $value, array $data, array $response): bool
    {
        return Upload::hashFrom($value) !== null;
    }

    /** {@inheritDoc} */
    protected function details(): array
    {
        return [];
    }
}

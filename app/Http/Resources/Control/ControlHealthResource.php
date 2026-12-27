<?php

namespace App\Http\Resources\Control;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ControlHealthResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'status' => $this->resource['status'],
            'version' => $this->resource['version'],
            'app_name' => $this->resource['app_name'],
            'subject_type' => $this->resource['subject_type'],
            'latency_ms' => $this->resource['latency_ms'],
            'checks' => $this->resource['checks'],
            'timestamp' => $this->resource['timestamp'],
        ];
    }
}

<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'nameBn' => $this->name_bn,
            'domain' => $this->domain,
            'customDomain' => $this->custom_domain,
            'subdomain' => $this->subdomain,
            'eiinNumber' => $this->eiin_number,
            'board' => $this->board,
            'establishedYear' => $this->settings['schoolProfile']['establishedYear'] ?? null,
            'email' => $this->email,
            'phone' => $this->phone,
            'hotlinePhone' => $this->settings['schoolProfile']['hotlinePhone'] ?? null,
            'address' => $this->address,
            'status' => $this->status,
            'branding' => $this->branding ?? [],
            'settings' => $this->settings ?? [
                'currency' => 'BDT',
                'currencySymbol' => '৳',
                'timezone' => 'Asia/Dhaka',
                'dateFormat' => 'DD/MM/YYYY',
                'language' => 'en',
            ],
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}

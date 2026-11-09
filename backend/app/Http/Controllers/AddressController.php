<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveCustomerAddressRequest;
use App\Models\Address;
use App\Services\CustomerAddressService;
use App\Services\StorefrontSession;
use Illuminate\Http\Request;

class AddressController extends Controller
{
    public function __construct(
        private readonly StorefrontSession $session,
        private readonly CustomerAddressService $addresses,
    ) {}

    private function address(Address $a): array
    {
        return ['id' => $a->id, 'label' => $a->label ?? '', 'receiver_name' => $a->receiver_name, 'receiver_phone' => $a->phone, 'province' => $a->province, 'district' => $a->district, 'ward' => $a->ward, 'street' => $a->street, 'isDefault' => $a->is_default];
    }

    public function addresses(Request $r)
    {
        return ['data' => $this->session->customer($r, true)->addresses()->orderByDesc('is_default')->orderBy('id')->get()->map(fn ($a) => $this->address($a))->all()];
    }

    public function saveAddress(SaveCustomerAddressRequest $r, ?string $id = null)
    {
        $u = $this->session->customer($r, true);

        return ['data' => $this->address($this->addresses->save($u, $r->validated(), $id))];
    }

    public function defaultAddress(Request $r, string $id)
    {
        $this->addresses->makeDefault($this->session->customer($r, true), $id);

        return $this->addresses($r);
    }

    public function deleteAddress(Request $r, string $id)
    {
        $this->addresses->delete($this->session->customer($r, true), $id);

        return response()->noContent();
    }
}

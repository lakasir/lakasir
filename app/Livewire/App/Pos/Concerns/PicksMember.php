<?php

namespace App\Livewire\App\Pos\Concerns;

use App\Models\Tenants\Member;
use App\Services\MobileApp\Pos\PosCart;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

/**
 * The member sheet (livewire.app.pos.partials.member-sheet): search by name, email or code,
 * pick or clear the order's member. Used by the cart and by payment (credit sales).
 */
trait PicksMember
{
    public string $memberSearch = '';

    /**
     * @return Collection<int, Member>
     */
    #[Computed]
    public function memberResults(): Collection
    {
        return $this->cart->searchMembers($this->memberSearch);
    }

    public function updatedMemberSearch(): void
    {
        unset($this->memberResults);
    }

    public function selectMember(?int $memberId): void
    {
        if ($this->attempt(fn (PosCart $cart) => $cart->selectMember($memberId))) {
            $this->closeSheet();
            $this->memberSelected();
        }
    }

    protected function memberSelected(): void {}
}

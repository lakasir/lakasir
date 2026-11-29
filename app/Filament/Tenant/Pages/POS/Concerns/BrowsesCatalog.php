<?php

namespace App\Filament\Tenant\Pages\POS\Concerns;

/**
 * Catalog: category tabs, search, paginated product grid/list, product details
 * sheet, barcode (camera + keyboard wedge). Views: pos/catalog/*.
 *
 * Owner: catalog area. Adds to the cart only through InteractsWithCart::addProduct().
 */
trait BrowsesCatalog
{
    public function mountCatalog(): void
    {
        //
    }
}

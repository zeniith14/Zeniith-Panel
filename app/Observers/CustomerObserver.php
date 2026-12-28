<?php

namespace App\Observers;

use App\Models\Customer;
use App\Support\CustomerFolder;
use App\Support\CustomerFolderManager;

/** Ogni nuovo cliente riceve subito la sua cartella documenti. */
class CustomerObserver
{
    public function __construct(
        private readonly CustomerFolder $folder,
        private readonly CustomerFolderManager $folderManager,
    ) {}

    public function created(Customer $customer): void
    {
        $this->folder->ensure($customer);
        $this->folderManager->rootFor($customer);
    }
}

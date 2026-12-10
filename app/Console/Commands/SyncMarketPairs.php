<?php

namespace App\Console\Commands;

use App\Services\Nobitex\MarketApiException;
use App\Services\Nobitex\MarketCatalog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('nobitex:smp')]
#[Description('Sync the active Nobitex market pairs')]
class SyncMarketPairs extends Command
{
    public function handle(MarketCatalog $catalog): int
    {
        $startTime = microtime(true);

        try {
            $summary = $catalog->refresh();
        } catch (MarketApiException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Market pairs synchronized successfully.');
        $this->info('Total valid pairs: '.$summary['total']);
        $this->info('Active pairs: '.$summary['active']);
        $this->info('Closed pairs: '.$summary['closed']);
        $this->info('Deactivated pairs: '.$summary['deactivated']);
        $this->info('Execution time: '.number_format(microtime(true) - $startTime, 2).' seconds');

        return self::SUCCESS;
    }
}

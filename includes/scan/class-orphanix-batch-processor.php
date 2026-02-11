<?php
class ORPHANIX_Batch_Processor {
    public function process_in_batches($items, $callback, $batch_size = 50) {
        $chunks = array_chunk($items, $batch_size);
        foreach ($chunks as $chunk) {
            foreach ($chunk as $item) {
                call_user_func($callback, $item);
            }
            // Allow other processes to run
            sleep(1);
        }
    }
}

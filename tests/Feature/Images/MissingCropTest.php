<?php

namespace Tests\Feature\Images;

use Tests\TestCase;

/**
 * A Croppa thumbnail URL of a file that does not exist. The Croppa route is registered outside the
 * "web" middleware group, so no $errors is shared with the views; the public 404 page includes the
 * flash messages ($errors->any()) and failed with "Undefined variable $errors" (500 instead of 404),
 * on Laravel 8 (production) as well.
 */
class MissingCropTest extends TestCase
{
    public function test_a_thumbnail_of_a_missing_file_is_a_normal_404()
    {
        $this->get('/storage/files/no-such-file-10x10.jpg')->assertNotFound();
    }
}

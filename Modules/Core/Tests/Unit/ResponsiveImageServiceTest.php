<?php

declare(strict_types=1);

namespace Modules\Core\Tests\Unit;

use App\Traits\UploadFileTrait;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Core\App\Jobs\OptimizeImageUploadJob;
use Modules\Core\App\Services\ResponsiveImageService;
use Tests\TestCase;

final class ResponsiveImageServiceTest extends TestCase
{
    public function test_variants_fit_each_box_and_preserve_the_stable_cover_key(): void
    {
        $storage = Storage::fake('s3');
        $path = 'products/cover.jpg';
        $storage->put($path, UploadedFile::fake()->image('cover.jpg', 1920, 1080)->get());

        $images = app(ResponsiveImageService::class);
        $variants = $images->generate('s3', $path, false);

        $this->assertSame(['thumbnail', 'medium', 'large'], array_column($variants, 'name'));
        $this->assertSame([320, 768, 1600], array_column($variants, 'width'));
        $this->assertSame([180, 432, 900], array_column($variants, 'height'));
        foreach ($variants as $variant) {
            $this->assertSame('image/webp', getimagesizefromstring($storage->get($variant['path']))['mime']);
        }
        $this->assertSame($storage->get($variants[2]['path']), $storage->get($path));
        $this->assertSame($variants, $images->generate('s3', $path, false));

        $images->delete('s3', $path);
        $this->assertSame([], $storage->allFiles());
        $this->assertSame([], $images->generate('s3', $path, false));
    }

    public function test_portrait_downscales_by_height_and_keeps_original_evidence(): void
    {
        $storage = Storage::fake('local');
        $path = 'payment-proofs/sample.png';
        $original = UploadedFile::fake()->image('sample.png', 180, 660)->get();
        $storage->put($path, $original);

        $variants = app(ResponsiveImageService::class)->generate('local', $path);

        $this->assertSame([320, 660, 660], array_column($variants, 'height'));
        $this->assertSame([87, 180, 180], array_column($variants, 'width'));
        $this->assertSame($variants[1]['path'], $variants[2]['path']);
        $this->assertSame($original, $storage->get($path));
    }

    public function test_shared_upload_dispatches_on_maintenance_queue_after_commit(): void
    {
        $storage = Storage::fake('s3');
        Queue::fake();
        $uploads = new class
        {
            use UploadFileTrait;
        };

        $path = $uploads->uploadFile(UploadedFile::fake()->image('logo.png'), 'products');
        $storage->assertExists($path);

        Queue::assertPushedOn('maintenance', OptimizeImageUploadJob::class, fn (OptimizeImageUploadJob $job): bool => $job->path === $path
            && $job->afterCommit === true && ! $job->preserveOriginal);
    }

    public function test_rolled_back_upload_leaves_no_original_or_derivatives(): void
    {
        $storage = Storage::fake('s3');
        $uploads = new class
        {
            use UploadFileTrait;
        };

        DB::beginTransaction();
        $path = $uploads->uploadFile(UploadedFile::fake()->image('avatar.png'), 'users');
        $storage->assertExists($path);
        DB::rollBack();

        $this->assertSame([], $storage->allFiles());
    }
}

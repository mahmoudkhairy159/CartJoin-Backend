<?php

namespace Modules\Core\App\Repositories;

use Modules\Core\App\Models\ContactMessage;
use Prettus\Repository\Eloquent\BaseRepository;

class ContactMessageRepository extends BaseRepository
{
    public function model()
    {
        return ContactMessage::class;
    }


    public function createNewContactMessage($data)
    {
        $data['status'] = ContactMessage::STATUS_OPEN;
        $data['user_id'] = auth()->id() ?? null;

        return $this->model->create($data);
    }
}

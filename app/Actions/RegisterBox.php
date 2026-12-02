<?php

namespace App\Actions;

use App\Models\Box;
use App\Models\User;
use App\Support\BoxLogo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

class RegisterBox
{
    public function handle(array $data, ?UploadedFile $logo = null): User
    {
        $box = null;
        $newPath = null;
        try {
            return DB::transaction(function () use ($data, $logo, &$box, &$newPath): User {
                $box = Box::create([
                    'name' => $data['box_name'], 'head_coach_name' => $data['head_coach_name'],
                    'timezone' => $data['timezone'] ?? 'America/Sao_Paulo',
                    'primary_color' => $data['primary_color'] ?? '#C8FA3C', 'secondary_color' => $data['secondary_color'] ?? '#38BDF8',
                ]);
                $box->modalities()->sync($data['modalities']);
                $user = new User(['name' => $data['name'], 'username' => $data['username'], 'password' => $data['password']]);
                $user->box()->associate($box);
                $user->role = 'admin';
                $user->save();
                if ($logo) {
                    $newPath = BoxLogo::store($box->id, $logo);
                    $box->update(['logo_path' => $newPath]);
                }

                return $user;
            });
        } catch (Throwable $error) {
            if ($newPath) {
                BoxLogo::delete($box->id, $newPath);
            }
            throw $error;
        }
    }
}

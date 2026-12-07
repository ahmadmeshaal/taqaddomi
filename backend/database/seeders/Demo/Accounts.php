<?php

namespace Database\Seeders\Demo;

use App\Models\Account\User;
use App\Models\Account\UserIdentity;
use App\Models\Account\UsernameRegistry;
use App\Models\Account\UserSetting;
use App\Models\Admin\Admin;
use App\Models\Tracking\Category;

final class Accounts
{
    public function populate(Dataset $d): void
    {
        $d->users = collect();
        $d->admins = collect();
        $n = $d->count('users');
        $super = Admin::superAdmins()->active()->whereHas('twoFactor', fn ($q) => $q->whereNotNull('confirmed_at'))->exists();
        $categories = Category::active()->pluck('id', 'slug');
        for ($i = 0; $i < $n; $i++) {
            $percent = 100 * $i / $n;
            $minor = $percent >= 65 && $percent < 75;
            $verified = $percent < 75 || $percent >= 85;
            $status = match (true) {
                $percent >= 97 => 'pending_deletion',
                $percent >= 93 => 'deactivated',
                $percent >= 92 && $percent < 93 && $super => 'banned',
                $percent >= 82 && $percent < 86 => 'suspended',
                default => 'active',
            };
            $age = $i === $n - 1 ? 0 : ($percent >= 75 ? 2 + $i % 40 : 90 + $i % 90);
            $joined = $d->ago($age);
            $public = $percent < 60 && $verified && ! $minor;
            $user = User::factory()->create([
                'full_name' => ['ليان', 'Omar', 'سلمى', 'Rami', 'نور', 'Maya', 'كريم', 'Dana'][$i % 8].' '.['Haddad', 'Mansour', 'النجار', 'عابد'][$i % 4].' '.($i + 1),
                'bio' => ['أتعلم البرمجة وأوثق مشاريعي الصغيرة.', 'University student balancing study and daily reading.', 'أطور لياقتي بخطوات ثابتة.', 'An artist building a daily drawing habit.', 'أقلل استخدام الهاتف وأحسن نومي.', 'Learning English through short daily exercises.', 'أبني معرض أعمالي المهنية.', 'Creating practical guides from my learning notes.'][$i % 8],
                'username' => sprintf('demo_%04d', $i + 1), 'email' => sprintf('learner%04d@example.test', $i + 1),
                'date_of_birth' => $d->reference->subYears($minor ? 16 : 22 + $i % 17),
                'email_verified_at' => $verified ? $joined : null, 'account_status' => $status,
                'account_visibility' => $public ? 'public' : 'private',
                'deactivated_at' => $status === 'deactivated' ? $d->reference : null,
                'deletion_requested_at' => $status === 'pending_deletion' ? $d->reference : null,
            ] + $d->stamp($age));
            UsernameRegistry::forceCreate(['username' => $user->username, 'user_id' => $user->id, 'status' => 'active'] + $d->stamp($age));
            UserSetting::forceCreate(['user_id' => $user->id, 'locale' => $i % 2 ? 'ar' : 'en',
                'theme' => ['system', 'dark', 'light'][$i % 3], 'timezone' => $i % 2 ? 'Asia/Amman' : 'UTC',
                'messaging_privacy' => $public ? 'everyone' : 'nobody', 'onboarding_state' => ['completed' => $verified],
                'notification_preferences' => ['security' => true, 'reminders' => true, 'marketing' => false],
                'ai_consent_at' => $public ? $joined : null] + $d->stamp($age));
            if ($i % 12 === 0) {
                UserIdentity::forceCreate(['user_id' => $user->id, 'provider' => 'google',
                    'provider_user_id' => 'fictional-google-'.$i, 'provider_email' => $user->email] + $d->stamp($age));
            }
            $user->interests()->attach([$categories[Persona::topic($i)[0]], $categories['habits']], $d->stamp($age));
            $d->users->push($user);
        }
        $d->publicUsers = $d->users->where('account_visibility', 'public')->values();
        for ($i = 0; $i < $d->count('admins'); $i++) {
            $d->admins->push(Admin::factory()->create(['username' => 'demo.review'.$i,
                'email' => 'demo-review'.$i.'@example.test', 'is_active' => $i !== 1] + $d->stamp(165)));
        }
    }
}

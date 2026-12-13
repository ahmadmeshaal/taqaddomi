<?php

namespace Database\Seeders\Core;

use App\Models\Tracking\Tag;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class TagSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'Laravel',
            'PHP',
            'React',
            'JavaScript',
            'TypeScript',
            'HTML',
            'CSS',
            'MySQL',
            'Flutter',
            'Git',
            'Backend',
            'Frontend',
            'Full Stack',
            'Artificial Intelligence',
            'Problem Solving',
            'English',
            'Reading',
            'Writing',
            'Running',
            'Gym',
            'Walking',
            'Meditation',
            'Productivity',
            'Time Management',
            'Study',
            'University',
            'Career',
            'Design',
            'Business',
            'Personal Growth',
        ] as $name) {
            Tag::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name]);
        }
    }
}

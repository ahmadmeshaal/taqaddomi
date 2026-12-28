@php $title = app()->isLocale('ar') ? ($post ? 'تعديل المنشور' : 'إنشاء منشور') : ($post ? 'Edit post' : 'Create post'); @endphp
<x-user.app :title="$title" current="profile">
    <div class="profile-content post-page">
        <header class="profile-page-heading"><h1>{{ $title }}</h1></header>
        <x-user.post-composer :post="$post" :source="$source" :request-id="$requestId" :audiences="$audiences" :version="$version" />
    </div>
</x-user.app>

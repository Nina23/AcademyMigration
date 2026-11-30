@extends('core::admin.master')

@section('title', __('Announcements'))

@section('content')

<item-list
    url-base="/api/announcements"
    locale="{{ config('typicms.content_locale') }}"
    fields="id,image_id,status,title,announcement_category_id,created_at"
    table="announcements"
    title="announcements"
    include="image"
    appends="thumb,category_title"
    :exportable="true"
    :searchable="['title']"
    :sorting="['title_translated']">

    <template slot="add-button" v-if="$can('create announcements')">
        @include('core::admin._button-create', ['module' => 'announcements'])
    </template>

    <template slot="columns" slot-scope="{ sortArray }">
        <item-list-column-header name="checkbox" v-if="$can('update announcements')||$can('delete announcements')"></item-list-column-header>
        <item-list-column-header name="edit" v-if="$can('update announcements')"></item-list-column-header>
        <item-list-column-header name="status_translated" sortable :sort-array="sortArray" :label="$t('Published')"></item-list-column-header>
        <item-list-column-header name="image" :label="$t('Image')"></item-list-column-header>
        <item-list-column-header name="title_translated" sortable :sort-array="sortArray" :label="$t('Title')"></item-list-column-header>
        <item-list-column-header name="category_title" :label="$t('Category')"></item-list-column-header>
        <item-list-column-header name="created_at" sortable :sort-array="sortArray" :label="$t('Created at')"></item-list-column-header>
    </template>

    <template slot="table-row" slot-scope="{ model, checkedModels, loading }">
        <td class="checkbox" v-if="$can('update announcements')||$can('delete announcements')"><item-list-checkbox :model="model" :checked-models-prop="checkedModels" :loading="loading"></item-list-checkbox></td>
        <td v-if="$can('update announcements')">@include('core::admin._button-edit', ['module' => 'announcements'])</td>
        <td><item-list-status-button :model="model"></item-list-status-button></td>
        <td><img :src="model.thumb" alt="" height="27"></td>
        <td>@{{ model.title_translated }}</td>
        <td>@{{ model.category_title }}</td>
        <td>@{{ model.created_at | date }}</td>
    </template>

</item-list>

@endsection

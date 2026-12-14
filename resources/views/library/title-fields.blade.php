<div class="row g-2">
    <label class="col-md-6">{{ __('Title') }}<input class="form-control" name="title" required maxlength="255" value="{{ old('title', $title->title ?? '') }}"></label>
    <label class="col-md-6">{{ __('Author or maker') }}<input class="form-control" name="author" required maxlength="255" value="{{ old('author', $title->author ?? '') }}"></label>
    <label class="col-md-4">{{ __('Subject') }}<input class="form-control" name="subject" required maxlength="255" value="{{ old('subject', $title->subject ?? '') }}"></label>
    <label class="col-md-4">{{ __('ISBN') }}<input class="form-control" name="isbn" maxlength="20" value="{{ old('isbn', $title->isbn ?? '') }}"></label>
    <label class="col-md-4">{{ __('Type') }}<select class="form-select" name="type"><option value="book">{{ __('Book') }}</option><option value="equipment" @selected(old('type', $title->type ?? 'book') === 'equipment')>{{ __('Equipment') }}</option></select></label>
</div>

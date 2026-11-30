@props(['value'])
<span class="badge badge-{{ method_exists($value, 'tone') ? $value->tone() : 'slate' }}">{{ $value->label() }}</span>

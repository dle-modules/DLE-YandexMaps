[ymaps]
<div data-ym-card>
    <template data-ym-balloon>
        <strong>{title}</strong>
        [image-1]<img src="{image-1}" alt="">[/image-1]
        [not-image-1][fullimage-1]<img src="{fullimage-1}" alt="">[/fullimage-1][/not-image-1]
        <p>{short-story limit="160"}</p>
    </template>
    <template data-ym-hint>{title}</template>
    {include file="engine/modules/ymaps.php?ymId={news-id}"}
</div>
[/ymaps]

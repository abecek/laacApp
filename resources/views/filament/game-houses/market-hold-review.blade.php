@php
    $house = $getRecord();
@endphp

<div class="space-y-3 text-sm text-gray-700 dark:text-gray-200">
    <p>A TFS operator must review this house before returning it to the market.</p>
    <ol class="list-decimal space-y-2 pl-5">
        <li>Review the contents and access lists. Resolve ownership using the game server's house tools.</li>
        <li>Confirm the house has no owner, native auction or held auction funds in TFS.</li>
        <li>
            For TFS house <strong>{{ $house->external_id }}</strong>, find the active entry in
            <code>engine_house_market_holds</code>. Use that entry's ownership revision when calling
            <code>laac_release_house_market_hold</code> with the reviewer and reason.
        </li>
        <li>Run <code>game:sync:houses</code> to publish the result in LAAC.</li>
    </ol>
</div>

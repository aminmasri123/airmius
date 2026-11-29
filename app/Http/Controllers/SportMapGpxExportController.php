<?php

namespace App\Http\Controllers;

use App\Models\SportRoute;
use App\Models\SportRouteTrack;
use App\Services\SportMapGpxService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SportMapGpxExportController extends Controller
{
    public function route(Request $request, SportRoute $sportRoute, SportMapGpxService $gpx): Response
    {
        abort_unless(SportRoute::query()->visibleTo($request->user())->whereKey($sportRoute->id)->exists(), 404);

        return $this->download($gpx->routeGpx($sportRoute), $gpx->filename($sportRoute->title));
    }

    public function track(Request $request, SportRouteTrack $sportRouteTrack, SportMapGpxService $gpx): Response
    {
        abort_unless(SportRouteTrack::query()->visibleTo($request->user())->whereKey($sportRouteTrack->id)->exists(), 404);

        return $this->download($gpx->trackGpx($sportRouteTrack), $gpx->filename($sportRouteTrack->title, 'airmius-track'));
    }

    private function download(string $contents, string $filename): Response
    {
        return response($contents, 200, [
            'Content-Type' => 'application/gpx+xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

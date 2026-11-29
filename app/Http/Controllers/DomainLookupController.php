<?php

namespace App\Http\Controllers;

use App\Models\DomainLookup;
use App\Services\IntelligenceQuery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class DomainLookupController extends Controller
{
    public function index(Request $request, IntelligenceQuery $query, int $project)
    {
        $query->projects($request->user()->id)->findOrFail($project);

        return DomainLookup::where('monitoring_project_id', $project)->latest('id')->paginate(10);
    }

    public function store(Request $request, IntelligenceQuery $query, int $project)
    {
        $query->projects($request->user()->id)->findOrFail($project);
        $input = $request->validate(['domain' => 'required|string|max:254', 'type' => 'required|in:A,AAAA,MX,NS,TXT,CNAME']);
        $domain = strtolower(preg_replace('/\.$/', '', trim($input['domain'])));
        if (! preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $domain) || strlen($domain) > 253 || preg_match('/\.(?:local|localhost|internal|lan|home|onion|invalid|test|example)\z/', $domain)) {
            throw ValidationException::withMessages(['domain' => 'Masukkan nama domain publik (gunakan Punycode untuk domain internasional), bukan URL atau alamat IP.']);
        }

        try {
            $response = Http::timeout(5)->connectTimeout(3)->withoutRedirecting()->acceptJson()
                ->get('https://dns.google/resolve', ['name' => $domain.'.', 'type' => $input['type']]);
        } catch (ConnectionException $e) {
            return response()->json(['message' => 'Resolver DNS tidak dapat dihubungi.'], 503);
        }
        $status = $response->json('Status');
        if (! $response->successful() || ! in_array($status, [0, 3], true) || $response->json('TC') === true) {
            return response()->json(['message' => 'Resolver DNS tidak memberikan jawaban yang dapat digunakan.'], 503);
        }

        $rows = $status === 0 ? $response->json('Answer', []) : [];
        if (! is_array($rows) || count($rows) > 200) {
            return response()->json(['message' => 'Jawaban resolver DNS tidak dapat diproses.'], 503);
        }
        $records = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['name'] ?? null) || ! is_int($row['type'] ?? null) || ! is_int($row['TTL'] ?? null) || ! is_string($row['data'] ?? null)) {
                return response()->json(['message' => 'Jawaban resolver DNS tidak dapat diproses.'], 503);
            }
            $records[] = ['name' => $row['name'], 'type' => $row['type'], 'ttl' => $row['TTL'], 'data' => $row['data']];
        }

        return response()->json(DomainLookup::create(['monitoring_project_id' => $project, 'domain' => $domain,
            'type' => $input['type'], 'dns_status' => $status, 'records' => $records]), 201);
    }
}

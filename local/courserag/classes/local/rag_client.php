<?php

namespace local_courserag\local;

defined('MOODLE_INTERNAL') || die();

class rag_client {
    public function ingest(array $chunks): array {
        $result = $this->post('ingest', ['chunks' => array_values($chunks)]);
        if (!isset($result['indexed_chunks']) || (int)$result['indexed_chunks'] !== count($chunks)) {
            throw new rag_service_exception();
        }
        return $result;
    }

    public function ingest_material(array $source): array {
        $files = [];
        $params = [];
        foreach ($source['files'] as $index => $file) {
            $field = 'file_' . $index;
            $files[] = [
                'field' => $field,
                'filename' => $file->get_filename(),
                'sha1' => $file->get_contenthash(),
                'mimetype' => $file->get_mimetype(),
            ];
            $params[$field] = $file;
        }

        $metadata = [
            'course_id' => (int)$source['course_id'],
            'course_name' => $source['course_name'],
            'cmid' => (int)$source['cmid'],
            'activity_name' => $source['activity_name'],
            'module_type' => $source['module_type'],
            'role' => $source['role'],
            'source_hash' => $source['source_hash'],
            'files' => $files,
            'text_sections' => $source['text'],
        ];
        try {
            $params['metadata'] = json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (\JsonException $exception) {
            throw new rag_service_exception();
        }

        $result = $this->post_multipart('ingest-source', $params);
        if (!isset($result['status']) || !in_array($result['status'], ['indexed', 'unsupported'], true)) {
            throw new rag_service_exception();
        }
        return $result;
    }

    public function delete_source(int $courseid, int $cmid): int {
        $result = $this->post('delete-source', [
            'course_id' => $courseid,
            'cmid' => $cmid,
        ]);
        if (!isset($result['removed_chunks']) || !is_numeric($result['removed_chunks'])) {
            throw new rag_service_exception();
        }
        return (int)$result['removed_chunks'];
    }

    public function ask(int $courseid, string $question, array $sources): array {
        $permissions = [];
        foreach ($sources as $source) {
            $permissions[] = [
                'cmid' => (int)$source['cmid'],
                'source_hash' => $source['source_hash'],
                'role' => $source['role'],
            ];
        }

        return $this->post('chat', [
            'course_id' => $courseid,
            'question' => $question,
            'allowed_sources' => $permissions,
        ]);
    }

    private function post(string $endpoint, array $payload): array {
        try {
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (\JsonException $exception) {
            throw new rag_service_exception();
        }
        return $this->post_body($endpoint, $body, ['Content-Type: application/json']);
    }

    private function post_multipart(string $endpoint, array $params): array {
        return $this->post_body($endpoint, $params, ['Expect:']);
    }

    private function post_body(string $endpoint, $body, array $contentheaders): array {
        $baseurl = getenv('RAG_API_URL') ?: 'http://rag-api:8000';
        $token = getenv('RAG_API_TOKEN');
        if ($baseurl !== 'http://rag-api:8000' || !$token) {
            throw new rag_service_exception();
        }

        // Moodle blocks private-network URLs by default; the target is fixed to this Compose service.
        $curl = new \curl(['ignoresecurity' => true]);
        $curl->setHeader([
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
            ...$contentheaders,
        ]);
        $options = $endpoint === 'ingest-source' ? ['CURLOPT_TIMEOUT' => 14400] : [];
        $response = $curl->post(rtrim($baseurl, '/') . '/' . $endpoint, $body, $options);
        $httpcode = (int)($curl->get_info()['http_code'] ?? 0);
        if ($httpcode < 200 || $httpcode >= 300 || !is_string($response)) {
            debugging('The private RAG service returned HTTP ' . $httpcode . '.', DEBUG_DEVELOPER);
            throw new rag_service_exception();
        }

        try {
            $decoded = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            debugging('The private RAG service returned invalid JSON.', DEBUG_DEVELOPER);
            throw new rag_service_exception();
        }

        if (!is_array($decoded)) {
            throw new rag_service_exception();
        }
        return $decoded;
    }
}

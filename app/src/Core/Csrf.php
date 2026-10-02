<?php
namespace MLMS\Core;
final class Csrf {
    public function __construct(private Session $session) {}
    public function valid(Request $request): bool { return hash_equals($this->session->token(),$request->post('csrf')); }
    public function field(): string { return '<input type="hidden" name="csrf" value="'.htmlspecialchars($this->session->token(),ENT_QUOTES,'UTF-8').'">'; }
}

<?php
namespace MLMS\Services;
use MLMS\Models\CustomerAccount;
use InvalidArgumentException;
final class CustomerPortalService {
    public function __construct(private CustomerAccount $account) {}
    public function perform(int $userId,string $action,array $input): string {
        if ($action==='save_profile') {
            $this->account->updateProfile($userId,$input);
            return 'Your profile was saved. Identity changes require a fresh KYC review at connected firms.';
        }
        if ($action==='select_firm') {
            $id=filter_var($input['firm_id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$id) throw new InvalidArgumentException('Choose an available firm.');
            $this->account->selectFirm($userId,$id);
            return 'Firm selected. You can now track your profile and KYC review with this firm.';
        }
        throw new InvalidArgumentException('Unknown action.');
    }
    public function dashboard(int $userId,string $query): array {
        $profile=$this->account->getProfile($userId);$connections=$this->account->connections($userId);$selected=null;
        foreach ($connections as $connection) if ((string)$connection['id']===(string)($profile['selected_firm_id']??'')) $selected=$connection;
        return ['profile'=>$profile,'connections'=>$connections,'selected'=>$selected,'firms'=>$this->account->listFirms($query),'query'=>$query];
    }
}

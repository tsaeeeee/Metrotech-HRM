<?php
namespace App\Domain\Workflows;

final class LeavePolicy
{
    // Statutory reference amounts are not annual quotas or upper limits on better company terms.
    public const RULES = [
        'annual'=>['rule'=>'Minimum 12 working days after 12 continuous months of employment.','basis'=>'UU 6/2023 · Article 79','event'=>false],
        'sick'=>['rule'=>'According to illness and medical needs; no fixed annual quota.','basis'=>'UU 13/2003 · Article 93','event'=>false],
        'menstrual'=>['rule'=>'First and second days of menstruation when pain prevents work, with employer notification.','basis'=>'UU 13/2003 · Article 81','event'=>true],
        'maternity'=>['rule'=>'At least 3 months. Up to 3 additional months for special conditions supported by a doctor’s certificate.','basis'=>'UU 4/2024 · Article 4','event'=>true],
        'miscarriage'=>['rule'=>'1.5 months, or according to a doctor/midwife’s certificate.','basis'=>'UU 4/2024 · Article 4; UU 13/2003 · Article 82','event'=>true],
        'marriage'=>['rule'=>'3 days per event.','basis'=>'UU 13/2003 · Article 93','event'=>true],
        'child_marriage'=>['rule'=>'2 days per event.','basis'=>'UU 13/2003 · Article 93','event'=>true],
        'child_circumcision'=>['rule'=>'2 days per event.','basis'=>'UU 13/2003 · Article 93','event'=>true],
        'child_baptism'=>['rule'=>'2 days per event.','basis'=>'UU 13/2003 · Article 93','event'=>true],
        'paternity_birth'=>['rule'=>'2 days, with up to 3 additional days or as agreed.','basis'=>'UU 4/2024 · Article 6','event'=>true],
        'paternity_miscarriage'=>['rule'=>'2 days per event.','basis'=>'UU 4/2024 · Article 6','event'=>true],
        'bereavement_family'=>['rule'=>'2 days for the death of a spouse, child, child-in-law, parent or parent-in-law.','basis'=>'UU 13/2003 · Article 93','event'=>true],
        'bereavement_household'=>['rule'=>'1 day for the death of a household family member.','basis'=>'UU 13/2003 · Article 93','event'=>true],
        'religious'=>['rule'=>'Sufficient time for religious obligations; duration verified for the event.','basis'=>'UU 13/2003 · Articles 80, 93','event'=>true],
        'state_duty'=>['rule'=>'According to the required state duty.','basis'=>'UU 13/2003 · Article 93','event'=>true],
        'permission'=>['rule'=>'Other permission under the employment agreement / company policy.','basis'=>'Company policy','event'=>false],
        'unpaid'=>['rule'=>'By agreement; no statutory annual quota.','basis'=>'Company policy','event'=>false],
    ];
    public static function validate(array $data): void
    {
        $rule = self::RULES[$data['type']];
        if ($rule['event'] && empty($data['event_date'])) WorkflowGuard::reject('Enter the event date (expected date for childbirth).');
        if ($data['type'] === 'miscarriage' && empty($data['supporting_reference'])) WorkflowGuard::reject('Provide the doctor or midwife recommendation reference.');
        if ($data['type'] === 'maternity') {
            $start = \Carbon\CarbonImmutable::parse($data['date_from']);
            $end = \Carbon\CarbonImmutable::parse($data['date_to']);
            if ($end->lessThan($start->addMonthsNoOverflow(3)->subDay())) WorkflowGuard::reject('Maternity leave must provide at least three months.');
            if ($end->greaterThan($start->addMonthsNoOverflow(3)->subDay()) && empty($data['supporting_reference'])) WorkflowGuard::reject('Additional maternity leave needs a doctor’s certificate reference for the special condition.');
        }
    }
    public static function needsVerification(string $type): bool { return self::RULES[$type]['event']; }
}

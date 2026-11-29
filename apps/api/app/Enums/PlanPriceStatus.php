<?php
namespace App\Enums;
enum PlanPriceStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Archived = 'archived';
}

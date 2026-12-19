<?php

namespace App;

enum AttendanceStatus: string
{
    case OnTime = 'on_time';
    case Late = 'late';
}

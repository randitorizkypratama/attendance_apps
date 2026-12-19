#Requirment

##Goal
Build Attendance Web
Clock in & out 
Recap / history for the employee and HR
 
#Goal
make import xls/csv for recap attendance before the web 
attendance late or on time clock in 

#page
login, clock & clock out, dashboard 

#roles
employee and HR

#Database
-users-
id (BIG InT, Auto increment PK)
name (varchar(255))
email (varchar(255))
password (varchar(255))
role (varchar(20) value : employee / hr)
created_at Timestamp
update_at Timestamp

-attendance-
id  (BIG InT, Auto increment PK)
users_id (FK from users table)
date (Date)
clock_in 
clock_out
status (varchar(20) value : on_time / late)
created_at Timestamp
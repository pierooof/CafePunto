UPDATE users SET phone = CONCAT('+34', phone) WHERE phone NOT LIKE '+%'

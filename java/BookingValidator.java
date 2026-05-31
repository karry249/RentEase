import java.time.LocalDate;
public class BookingValidator {
  public static boolean isValid(LocalDate start, LocalDate end) { return start != null && end != null && end.isAfter(start); }
}
